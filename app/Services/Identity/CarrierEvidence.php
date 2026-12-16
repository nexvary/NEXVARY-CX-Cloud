<?php

namespace App\Services\Identity;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Trusted synthetic reconciliation lab. No web ingestion, customer writes or live account. */
final class CarrierEvidence
{
    public static function lab(string $tenant,string $call,array $binding,array $records,array $events): array
    {
        abort_unless(app()->runningInConsole() && app()->environment('testing','ci')
            && count($records)<=100 && count($events)<=24,403);
        $decision = DB::table('caller_identity_decisions as d')
            ->join('call_records as c',fn ($j)=>$j->on('c.tenant_id','=','d.tenant_id')
                ->on('c.uuid','=',DB::raw('CAST(d.call_id AS TEXT)'))->on('c.trunk_id','=','d.gateway'))
            ->where('d.tenant_id',$tenant)->where('d.call_id',$call)->where('c.direction','outbound')
            ->first(['d.gateway','d.line','c.started_at','c.destination_number','c.billable_seconds']);
        abort_unless($decision && $decision->line===($binding['line'] ?? null)
            && $decision->gateway===($binding['gateway'] ?? null),409);
        $local = ['tenant'=>$tenant,'gateway'=>$decision->gateway,'at'=>strtotime($decision->started_at),
            'destinationHash'=>hash_hmac('sha256',ltrim($decision->destination_number,'+'),app('encrypter')->getKey()),
            'seconds'=>(int)$decision->billable_seconds] + array_intersect_key($binding,
                array_flip(['connection','ref','outboundSip']));
        $match = CarrierDiagnostics::correlate($local,$records,true);
        $summary = ['status'=>$match['status'],'differences'=>$match['differences'] ?? [],'events'=>[]];
        if ($match['status']==='EXACT_MATCH') {
            $record = collect($records)->first(fn ($row)=>($row['ref'] ?? null)===$local['ref']
                && ($row['tenant'] ?? null)===$tenant && ($row['gateway'] ?? null)===$decision->gateway
                && ($row['connection'] ?? null)===$local['connection']);
            abort_unless($record,409);
            if (is_string($record['cost'] ?? null) && preg_match('/\A\d{1,10}(?:\.\d{1,10})?\z/',$record['cost'])
                && is_string($record['currency'] ?? null) && preg_match('/\A[A-Z]{3}\z/',$record['currency'])) {
                $summary['cost'] = $record['cost'];
                $summary['currency'] = $record['currency'];
            }
            $external = array_filter($events,fn ($e)=>($e['tenant'] ?? null)===$tenant
                && ($e['ref'] ?? null)===$local['ref']
                && in_array($e['source'] ?? null,['recipient','provider','carrier_trace'],true));
            $summary['events'] = CarrierDiagnostics::assess($call,$external)['events'];
        }
        // One bound projection per lab call. Never retain telephone numbers, traces or provider identifiers.
        $key = 'cid:carrier:'.$tenant.':'.$call;
        Cache::put($key,$summary,300);
        return $summary;
    }

    public static function projection(string $tenant,string $call): ?array
    {
        return app()->environment('testing','ci') ? Cache::get('cid:carrier:'.$tenant.':'.$call) : null;
    }
}
