<?php

namespace App\Services\Identity;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Inspector
{
    public static function audit(string $tenant, string $call, string $reason, bool $private): void
    {
        DB::table('audit_logs')->insert(['id'=>Str::uuid(),'tenant_id'=>$tenant,'model_id'=>$call,
            'model_type'=>'caller_identity','action'=>'caller.identity.denied','created_at'=>now(),'updated_at'=>now(),
            'new_values'=>json_encode(['reason'=>in_array($reason,['identity','concurrency','destination','spending'],true)
                ? $reason : 'unavailable','privacy'=>$private],JSON_THROW_ON_ERROR)]);
    }

    // Only authenticated XML CDR variables. No SIP body, endpoint header, or credentials.
    public static function observe(string $tenant, string $uuid, string $cause): void
    {
        if (!preg_match('/\Asip:([1-6][0-9]{2})\z/i',rawurldecode($cause),$m)) {
            return;
        }
        $key = 'cid:observed:'.$tenant;
        try {
            Cache::lock($key.':lock',5)->get(function () use ($key,$uuid,$m) {
                $events = self::recent($key);
                $events[$uuid] ??= ['code'=>(int)$m[1],'observed'=>time()];
                Cache::put($key,array_slice($events,-250,null,true),86400);
            });
        } catch (\Throwable) {
            // Diagnostics may be unavailable, but never interrupt settlement.
        }
    }

    // Only the isolated SIPp fixture can attach a trace. No HTTP upload path.
    public static function lab(string $tenant, string $uuid, string $input, bool $verifiedPair = false): void
    {
        abort_unless(app()->runningInConsole() && app()->environment('ci','testing')
            && DB::table('caller_identity_decisions')->where('tenant_id',$tenant)->where('call_id',$uuid)->exists()
            && strlen($input)<=2048,403);
        $rows = [];
        foreach (explode("\n",trim($input)) as $line) {
            abort_unless(preg_match('~^CID-LAB ([0-9:./ -]{12,36}) (FS>lab|lab>FS) (INVITE|ACK|BYE|CANCEL|[1-6][0-9]{2})$~D',$line,$m),422);
            $rows[] = ['time'=>$m[1],'out'=>$m[2]==='FS>lab','message'=>$m[3]];
        }
        abort_unless(count($rows)<=24 && $rows[0]['message']==='INVITE' && $rows[0]['out'],422);
        Cache::put('cid:lab:'.$tenant,['uuid'=>$uuid,'rows'=>$rows,'verified'=>$verifiedPair ? time() : null],300);
    }

    private static function recent(string $key): array
    {
        return array_filter(Cache::get($key,[]),fn ($item)=>$item['observed'] > time()-86400);
    }

    /** Trusted console adapter for an independently mapped outbound leg. No SIP values. */
    public static function observeOutbound(string $tenant, string $call, string $gateway, array $presence): void
    {
        abort_unless(app()->runningInConsole() && Str::isUuid($call) && Str::isUuid($gateway)
            && DB::table('call_records')->where('tenant_id',$tenant)->where('uuid',$call)
                ->where('direction','outbound')->where('trunk_id',$gateway)->exists(),403);
        $flags = [];
        foreach (['Privacy','P-Asserted-Identity','From','P-Preferred-Identity','Remote-Party-ID'] as $name) {
            if (is_bool($presence[$name] ?? null)) $flags[$name] = $presence[$name];
        }
        if ($flags) Cache::put("cid:headers:$tenant:$gateway:$call",$flags,300);
    }

    public static function history(string $tenant, array $filter): array
    {
        $query = DB::table('call_records as c')->where('c.tenant_id',$tenant)->where('c.direction','outbound')
            ->leftJoin('caller_identity_decisions as d', fn ($j)=>$j->on('d.tenant_id','=','c.tenant_id')
                ->on(DB::raw('CAST(d.call_id AS TEXT)'),'=','c.uuid'))
            ->leftJoin('trunks as g',fn ($j)=>$j->on('g.tenant_id','=','c.tenant_id')->on('g.id','=','c.trunk_id')->whereNull('g.deleted_at'))
            ->leftJoin('billing_accounts as a',fn ($j)=>$j->on('a.id','=','c.billing_account_id')->on('a.tenant_id','=','c.tenant_id'))
            ->leftJoin('call_charges as fee',fn ($j)=>$j->on('fee.call_record_id','=','c.id')->on('fee.billing_account_id','=','a.id'));
        if (isset($filter['call_id'])) $query->where('c.uuid',strtolower($filter['call_id']));
        if (isset($filter['day'])) {
            $day = new \DateTimeImmutable($filter['day'], new \DateTimeZone('UTC'));
            $query->where('c.started_at','>=',$day->format('c'))->where('c.started_at','<',$day->modify('+1 day')->format('c'));
        }
        $events = self::recent('cid:observed:'.$tenant);
        $rows = $query->orderByDesc('c.started_at')->orderBy('c.id')->offset(25*(($filter['page'] ?? 1)-1))->limit(26)
            ->get(['c.uuid','c.started_at','c.duration_seconds','c.billable_seconds','c.hangup_cause','c.destination_number',
                'c.phone_private','d.privacy','d.gateway as admitted','g.id as gateway','g.provider','g.preset_key',
                'fee.amount','fee.currency']);
        $refresh = $filter['refresh'] ?? false;
        if ($refresh) abort_unless($rows->count()===1,409);
        $items = [];
        foreach ($rows->take(25) as $r) {
            if (!Str::isUuid($r->uuid)) continue;
            $at = strtotime($r->started_at);
            $provider = ['status'=>'PROVIDER_RECORD_UNAVAILABLE'];
            if ($r->admitted && $r->admitted !== $r->gateway) {
                $provider = ['status'=>'CONFLICTING_EVIDENCE'];
            } elseif ($at && $r->gateway && strtolower($r->preset_key ?: $r->provider ?: '') === 'telnyx') {
                $provider = TelnyxRecords::lookup(['tenant'=>$tenant,'uuid'=>$r->uuid,'gateway'=>$r->gateway,
                    'at'=>$at,'destination'=>$r->destination_number,'seconds'=>$r->duration_seconds,
                    'cost'=>$r->amount,'currency'=>$r->currency], (bool)$refresh);
            }
            $items[] = ['call_id'=>$r->uuid,'gateway'=>$r->gateway,'started'=>$at,'duration'=>$r->duration_seconds,
                'billable'=>$r->billable_seconds,'local_amount'=>$r->amount,'local_currency'=>$r->currency,
                'cause'=>in_array($r->hangup_cause,['NORMAL_CLEARING','NO_ANSWER','USER_BUSY','CALL_REJECTED'],true) ? $r->hangup_cause : 'UNKNOWN',
                'destination'=>preg_match('/\A\+?[0-9]{7,15}\z/',(string)$r->destination_number) ? '••••'.substr($r->destination_number,-3) : null,
                'masked'=>$r->phone_private,'privacy'=>$r->admitted ? (bool)$r->privacy : null,
                'headers'=>$r->gateway ? Cache::get("cid:headers:$tenant:$r->gateway:$r->uuid") : null,
                'sip'=>$events[$r->uuid] ?? null,'carrier'=>$provider];
        }
        return ['items'=>$items,'more'=>$rows->count()>25];
    }

    public static function decisions(string $tenant, array $filter)
    {
        $events = self::recent('cid:observed:'.$tenant);
        $lab = app()->environment('ci','testing') ? Cache::get('cid:lab:'.$tenant) : null;
        $query = DB::table('caller_identity_decisions as d')->where('d.tenant_id',$tenant)
            ->leftJoin('call_records as c', fn ($j)=>$j->on('c.tenant_id','=','d.tenant_id')->on('c.uuid','=',DB::raw('CAST(d.call_id AS TEXT)')))
            ->leftJoin('billing_accounts as a',fn ($j)=>$j->on('a.id','=','c.billing_account_id')->on('a.tenant_id','=','d.tenant_id'))
            ->leftJoin('call_charges as fee',fn ($j)=>$j->on('fee.call_record_id','=','c.id')->on('fee.billing_account_id','=','a.id'))
            ->leftJoin('trunks as g',fn ($j)=>$j->on('g.tenant_id','=','d.tenant_id')->on('g.id','=','d.gateway'));
        foreach (['call_id','gateway','line','identity','privacy'] as $field) {
            if (isset($filter[$field])) {
                $query->where('d.'.$field,$filter[$field]);
            }
        }
        if (isset($filter['day'])) $query->whereDate('d.created_at',$filter['day']);
        if (isset($filter['provider'])) $query->where(fn ($q)=>$q->where('g.provider',$filter['provider'])->orWhere('g.preset_key',$filter['provider']));
        if (isset($filter['sip'])) {
            $query->whereIn('d.call_id',array_keys(array_filter($events,fn ($e)=>$e['code']===(int)$filter['sip'])));
        }
        match ($filter['result'] ?? '') {
            'pending'=>$query->whereNull('c.ended_at'),
            'answered'=>$query->whereNotNull('c.answered_at'),
            'failed'=>$query->whereNotNull('c.ended_at')->whereNull('c.answered_at'),
            default=>null,
        };
        return $query->orderByDesc('d.created_at')->orderByDesc('d.call_id')->simplePaginate(25,[
            'd.*','fee.amount as local_amount','fee.currency as local_currency','c.trunk_id as actual','c.ended_at','c.started_at','c.answered_at','c.duration_seconds','c.billable_seconds',
            'c.hangup_cause','c.caller_leg_media_packets','c.caller_leg_mos','c.rated','c.destination_number',
            'g.provider','g.preset_key'])->appends($filter)->through(function ($row) use ($events,$lab,$tenant) {
                $row->ladder = ($lab['uuid'] ?? null) === $row->call_id ? $lab['rows'] : [];
                $at = strtotime($row->created_at);
                $evidence = [];
                if ($row->privacy) {
                    foreach (['PRIVACY_REQUESTED','POLICY_APPROVED'] as $state) {
                        $evidence[] = ['call'=>$row->call_id,'source'=>'admission','state'=>$state,'at'=>$at];
                    }
                }
                if ($row->ladder && isset($lab['verified'])) {
                    $evidence[] = ['call'=>$row->call_id,'source'=>'wire','state'=>'OUTBOUND_HEADER_VERIFIED','at'=>$lab['verified']];
                }
                $row->carrier = CarrierEvidence::projection($tenant,$row->call_id);
                foreach ($row->carrier['events'] ?? [] as $external) {
                    $evidence[] = ['call'=>$row->call_id]+$external;
                }
                $row->verification = CarrierDiagnostics::assess($row->call_id,$evidence);
                $row->admitted_at = $at;
                $row->provider = $row->preset_key ?: $row->provider;
                $row->sip = $events[$row->call_id] ?? null;
                $row->destination = preg_match('/^\+?[0-9]{7,15}$/D',(string)$row->destination_number)
                    ? '••••'.substr($row->destination_number,-3) : null;
                unset($row->destination_number,$row->preset_key);
                if (!in_array($row->hangup_cause,['NORMAL_CLEARING','USER_BUSY','CALL_REJECTED','NO_ANSWER',
                    'ORIGINATOR_CANCEL','NORMAL_TEMPORARY_FAILURE','UNALLOCATED_NUMBER','GATEWAY_DOWN'],true)) {
                    $row->hangup_cause = null;
                }
                return $row;
            });
    }
}
