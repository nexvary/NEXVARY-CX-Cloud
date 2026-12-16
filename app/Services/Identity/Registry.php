<?php

namespace App\Services\Identity;

use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\PBX\CallerPrivacy;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Registry
{
    public static function revisions(string $tenant): \Illuminate\Database\Query\Builder
    {
        return DB::table('caller_identity_revisions')->where('tenant_id', $tenant);
    }

    private static function seal(object $row, string $previous, ?string $key = null): string
    {
        return hash_hmac('sha256', json_encode(['cid-v1', $row->tenant_id, $row->revision, $row->operation,
            $row->actor, $row->action, $row->snapshot, $previous], JSON_THROW_ON_ERROR), $key ?? app('encrypter')->getKey());
    }

    private static function valid(object $row, string $previous): bool
    {
        foreach (app('encrypter')->getAllKeys() as $key) {
            if (hash_equals(self::seal($row,$previous,$key),$row->seal)) {
                return true;
            }
        }
        return false;
    }

    // Offline integrity check. A previously exported head must remain a prefix.
    public static function checkpoint(string $tenant, ?array $anchor = null): array
    {
        $version = 0;
        $seal = '';
        if ($anchor !== null) {
            abort_unless(($anchor['tenant'] ?? null) === $tenant && is_int($anchor['revision'] ?? null)
                && $anchor['revision'] > 0 && is_string($anchor['seal'] ?? null),409);
        }
        foreach (self::revisions($tenant)->orderBy('revision')->cursor() as $row) {
            abort_unless(++$version === $row->revision && self::valid($row,$seal),409);
            $state = json_decode(Crypt::decryptString($row->snapshot),true,32,JSON_THROW_ON_ERROR);
            abort_unless($state['revision'] === $version,409);
            $seal = $row->seal;
            if ($anchor && $version === $anchor['revision']) {
                abort_unless(hash_equals($anchor['seal'],$seal),409);
            }
        }
        abort_if(!$version || ($anchor && $version < $anchor['revision']),409);

        return ['tenant'=>$tenant,'revision'=>$version,'seal'=>$seal];
    }

    public static function read(string $tenant, ?int $version = null): array
    {
        $row = self::revisions($tenant)->when($version !== null, fn ($q) => $q->where('revision', $version))
            ->orderByDesc('revision')->first();
        if (!$row) {
            abort_if($version !== null, 404);

            return ['revision'=>0, 'pool'=>[], 'rules'=>[], 'privacy'=>'disabled', 'required'=>false];
        }
        $previous = $row->revision > 1 ? self::revisions($tenant)->where('revision', $row->revision - 1)->value('seal') : '';
        abort_unless(is_string($previous) && self::valid($row, $previous), 409);

        return json_decode(Crypt::decryptString($row->snapshot), true, 32, JSON_THROW_ON_ERROR);
    }

    public static function change(string $tenant, string $actor, bool $owner, array $input): int
    {
        return DB::transaction(function () use ($tenant, $actor, $owner, $input) {
            Tenant::whereKey($tenant)->where('status', 'active')->lockForUpdate()->firstOrFail();
            $existing = self::revisions($tenant)->where('operation', $input['operation'])->first();
            if ($existing) {
                abort_unless($existing->actor === $actor && $existing->action === $input['action'], 409);

                $prior = self::read($tenant, $existing->revision);
                abort_unless(hash_equals($prior['operationDigest'] ?? '',hash('sha256',serialize($input))),409);
                return $existing->revision;
            }
            $state = self::read($tenant);
            abort_unless($state['revision'] === (int) $input['revision'], 409);
            $pool = &$state['pool'];
            $id = $input['id'] ?? '';
            $action = $input['action'];
            if ($action === 'add') {
                abort_unless(!$owner || isset($input['inventory']), 422);
                abort_unless(count($pool) < 250 && Selector::number($input['number']), 422);
                abort_if(in_array($input['number'], array_column($pool, 'number'), true), 409);
                $bindings = [];
                foreach ($input['gateways'] as $key) {
                    $gateway = Trunk::forTenant($tenant)->whereNull('deleted_at')->findOrFail($key);
                    abort_unless(Carrier::adapter($gateway) !== null, 422);
                    $bindings[$key] = CallerPrivacy::binding($gateway);
                }
                abort_unless(OutboundRoute::forTenant($tenant)->whereIn('trunk_id', array_keys($bindings))
                    ->whereIn('id', $input['routes'])->count() === count($input['routes']), 422);
                $groups = $input['groups'] ?? [];
                abort_unless(\App\Models\TenantUserGroup::where('tenant_id',$tenant)->whereIn('id',$groups)->count() === count($groups), 422);
                $lines = Extension::forTenant($tenant)->whereNull('deleted_at')->whereIn('id', $input['lines'])->get();
                abort_unless($lines->count() === count($input['lines']), 422);
                $id = (string) Str::uuid();
                $pool[$id] = ['id'=>$id, 'tenant'=>$tenant, 'number'=>$input['number'], 'label'=>$input['label'],
                    'creator'=>$actor, 'imported'=>$owner && isset($input['inventory']), 'kind'=>$input['kind'], 'expires'=>strtotime($input['until']),
                    'state'=>'pending', 'bindings'=>$bindings, 'routes'=>$input['routes'], 'lines'=>$input['lines'],
                    'scopes'=>$lines->mapWithKeys(fn ($line) => [$line->id=>$line->phoneScope()])->all(),
                    'groups'=>$groups, 'private'=>(bool) $input['private']];
            } elseif ($action === 'policy') {
                $state['policySet'] = true;
                $state['privacy'] = $input['privacy'];
                $state['linePrivacy'] = [];
                if (!empty($input['line_privacy'])) {
                    $lines = Extension::forTenant($tenant)->whereNull('deleted_at')->whereIn('id', array_keys($input['line_privacy']))->get();
                    abort_unless($lines->count() === count($input['line_privacy']), 422);
                    foreach ($lines as $line) {
                        $state['linePrivacy'][$line->id] = ['scope'=>$line->phoneScope(), 'mode'=>$input['line_privacy'][$line->id]];
                    }
                }
                $state['required'] = (bool) $input['required'];
            } elseif ($action === 'restore') {
                // Never restore an old grant, expiry, assignment or privacy permission.
                $state['rules'] = self::read($tenant, (int) $input['version'])['rules'];
            } elseif ($action === 'toggle') {
                abort_unless(isset($state['rules'][$id]), 404);
                $state['rules'][$id]['enabled'] = !$state['rules'][$id]['enabled'];
            } else {
                abort_unless(isset($pool[$id]), 404);
                $item = &$pool[$id];
                if ($action === 'revoke') {
                    abort_unless(isset(Tenant::findOrFail($tenant)->settings[\App\Services\PBX\OutboundAdmission::POLICY]),409);
                    $state['revoked'][$id] = $item['number'];
                    $item['state'] = 'revoked';
                    unset($item['verifier'],$item['evidence']);
                } elseif (isset($state['revoked'][$id])) {
                    abort(409);
                } elseif ($action === 'rule') {
                    abort_unless(count($state['rules']) < 250 && Selector::state($item, time()) === 'active', 409);
                    $key = (string) Str::uuid();
                    foreach ($state['rules'] as $old) {
                        abort_if($old['enabled'] && $old['priority'] === (int) $input['priority']
                            && $old['conditions'] == $input['conditions'], 409);
                    }
                    $state['rules'][$key] = ['id'=>$key, 'identity'=>$id, 'conditions'=>$input['conditions'],
                        'priority'=>(int) $input['priority'], 'enabled'=>true];
                } elseif ($action === 'verify') {
                    abort_unless(($owner || ($item['imported'] ?? false)) && $actor !== $item['creator'], 403);
                    // Independent review of carrier evidence for this exact number and gateway set.
                    abort_unless($item['state'] !== 'active', 409);
                    foreach ($item['bindings'] as $gateway => $binding) {
                        abort_unless(CallerPrivacy::binding(Trunk::forTenant($tenant)->whereNull('deleted_at')
                            ->findOrFail($gateway)) === $binding, 409);
                    }
                    $item['evidence'] = $input['reference'];
                    $item['verifier'] = $actor;
                    $item['state'] = 'verified';
                    $item['expires'] = strtotime($input['until']);
                } else {
                    abort_unless(in_array($action, ['active','suspended','disabled','rejected'], true), 422);
                    if ($action === 'active') {
                        abort_unless(in_array(Selector::state($item, time()), ['verified','disabled'], true)
                            && isset($item['verifier'], $item['evidence']), 409);
                    } elseif ($action !== 'disabled' || !in_array($item['state'], ['active','verified','disabled'], true)) {
                        unset($item['verifier'], $item['evidence']);
                    }
                    $item['state'] = $action;
                }
            }
            $state['operationDigest'] = hash('sha256',serialize($input));
            $previous = self::revisions($tenant)->where('revision', $state['revision'])->value('seal') ?? '';
            $row = (object) ['tenant_id'=>$tenant, 'revision'=>++$state['revision'], 'operation'=>$input['operation'],
                'actor'=>$actor, 'action'=>$action, 'created_at'=>now(),
                'snapshot'=>Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR))];
            $row->seal = self::seal($row, $previous);
            DB::table('caller_identity_revisions')->insert((array) $row);
            DB::table('audit_logs')->insert(['id'=>Str::uuid(), 'tenant_id'=>$tenant, 'user_id'=>$actor,
                'action'=>'caller.identity.'.$action, 'model_type'=>'caller_identity', 'created_at'=>now(), 'updated_at'=>now(),
                'new_values'=>json_encode(['revision'=>$state['revision'], 'seal'=>$row->seal,'channel'=>$input['auditChannel'] ?? 'service',
                    'mfa'=>isset($input['auditChannel']),'import'=>isset($input['inventory'])], JSON_THROW_ON_ERROR)]);

            return $state['revision'];
        });
    }
}
