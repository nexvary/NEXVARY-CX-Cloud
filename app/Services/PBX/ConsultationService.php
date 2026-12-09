<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ConsultationService
{
    private const OPEN = ['starting', 'ringing', 'consulting'];

    public function __construct(private readonly FreeSwitchService $switch) {}

    public function start(User $actor, string $operator, string $extensionId): array
    {
        $tenant = $this->activeTenant($actor);
        $extension = Extension::forTenant($tenant->id)->where('enabled', true)->findOrFail($extensionId);

        return $this->withSwitch($tenant, function (Tenant $tenant, string $domain) use ($actor, $operator, $extension) {
            abort_unless(Str::isUuid($operator) && $this->belongs($operator, $domain), 404);
            $caller = $this->variable($operator, 'signal_bond');
            abort_unless(Str::isUuid($caller) && $this->belongs($caller, $domain)
                && $this->variable($caller, 'signal_bond') === $operator
                && $this->answered($caller) && $this->answered($operator), 409, __('consultation.needs_bridge'));
            foreach ([$operator, $caller] as $party) {
                abort_if(Cache::has('pbx:consultation-start:'.$party) || Str::isUuid($this->variable($party, 'soft_holding_uuid')),
                    409, __('consultation.already_started'));
            }
            abort_if(in_array($extension->number, [$this->variable($operator, 'sip_auth_username'), $this->variable($operator, 'dialed_user')], true),
                422, __('consultation.same_extension'));

            $id = (string) Str::uuid();
            $record = [
                'id' => $id, 'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'operator' => $operator,
                'caller' => $caller, 'destination' => $extension->number, 'started_at' => now()->getTimestamp(),
            ];
            Cache::put($this->key($id), $record, now()->addHours(4));
            foreach ([$operator, $caller] as $party) {
                Cache::put('pbx:consultation-start:'.$party, $id, now()->addSeconds(25));
            }
            // Keep the identifier even when the queue response is lost. The next
            // read checks the switch before reporting an outcome.
            $this->switch->queueConsultation($operator, $id, $extension->number, $domain);

            return $this->response($record, 'starting');
        });
    }

    public function status(User $actor, string $id): array
    {
        $record = $this->recordFor($actor, $id);
        if (isset($record['final'])) {
            return $this->response($record, $record['final']);
        }

        return $this->withSwitch($this->activeTenant($actor), fn (Tenant $tenant, string $domain) =>
            $this->response($record, $this->observe($this->recordFor($actor, $id), $domain)));
    }

    public function finish(User $actor, string $id, bool $complete): array
    {
        $this->recordFor($actor, $id);

        return $this->withSwitch($this->activeTenant($actor), function (Tenant $tenant, string $domain) use ($actor, $id, $complete) {
            $record = $this->recordFor($actor, $id);
            $state = $this->observe($record, $domain);
            if ($state === ($complete ? 'completed' : 'restored')) {
                return $this->response($record, $state);
            }
            abort_unless($state === 'consulting' || (!$complete && $state === 'ringing'), 409, __('consultation.not_ready'));
            // In FreeSWITCH's attended transfer, ending the consultation leg restores
            // the original bridge. Ending the operator leg connects the two others.
            $leg = $complete ? $record['operator'] : $record['id'];
            abort_unless($this->belongs($leg, $domain), 409, __('consultation.not_ready'));
            abort_unless(trim((string) $this->switch->api("uuid_kill {$leg} NORMAL_CLEARING")) === '+OK',
                503, __('consultation.switch_unavailable'));
            $record['seen'] = true;
            for ($attempt = 0; $attempt < 12; $attempt++) {
                $state = $this->observe($record, $domain);
                if (!in_array($state, self::OPEN, true)) {
                    break;
                }
                usleep(100_000);
            }

            return $this->response($record, $state);
        });
    }

    private function observe(array $record, string $domain): string
    {
        if (isset($record['final'])) {
            return $record['final'];
        }
        $caller = $record['caller'];
        $operator = $record['operator'];
        $destination = $record['id'];
        $callerLive = $this->belongs($caller, $domain);
        $operatorLive = $this->belongs($operator, $domain);
        $destinationLive = $this->belongs($destination, $domain);
        if ($callerLive && $destinationLive && $this->pair($caller, $destination)) {
            return $this->finalize($record, 'completed');
        }
        if (!$callerLive) {
            return $this->finalize($record, 'ended');
        }
        if (!$operatorLive) {
            // The switch may still be connecting the surviving legs after hangup.
            return $destinationLive ? 'starting' : $this->finalize($record, 'ended');
        }
        if ($this->variable($operator, 'soft_holding_uuid') === $caller) {
            if (!isset($record['seen'])) {
                Cache::put($this->key($record['id']), $record + ['seen' => true], now()->addHours(4));
            }
            if ($destinationLive && $this->answered($destination) && $this->pair($operator, $destination)) {
                return 'consulting';
            }
            return $destinationLive ? 'ringing' : 'starting';
        }
        if ((!isset($record['seen']) && now()->getTimestamp() - $record['started_at'] <= 23) || $destinationLive) {
            return 'starting';
        }

        return $this->finalize($record, $this->pair($caller, $operator) ? 'restored' : 'ended');
    }

    private function pair(string $left, string $right): bool
    {
        return $this->variable($left, 'signal_bond') === $right && $this->variable($right, 'signal_bond') === $left;
    }

    private function answered(string $leg): bool
    {
        return $this->variable($leg, 'endpoint_disposition') === 'ANSWER';
    }

    private function belongs(string $leg, string $domain): bool
    {
        $exists = $this->switch->api("uuid_exists {$leg}");
        abort_unless(is_string($exists) && in_array(trim($exists), ['true', 'false'], true), 503, __('consultation.switch_unavailable'));

        return trim($exists) === 'true' && $this->variable($leg, 'domain_name') === $domain;
    }

    private function variable(string $leg, string $name): string
    {
        $value = $this->switch->api("uuid_getvar {$leg} {$name}");
        abort_if($value === false, 503, __('consultation.switch_unavailable'));

        return trim($value);
    }

    private function finalize(array $record, string $state): string
    {
        Cache::put($this->key($record['id']), $record + ['final' => $state], now()->addMinutes(10));
        foreach ([$record['operator'], $record['caller']] as $party) {
            $key = 'pbx:consultation-start:'.$party;
            if (Cache::get($key) === $record['id']) {
                Cache::forget($key);
            }
        }

        return $state;
    }

    private function response(array $record, string $state): array
    {
        return ['id' => $record['id'], 'destination' => $record['destination'], 'state' => $state];
    }

    private function recordFor(User $actor, string $id): array
    {
        abort_unless($actor->tenant_id !== null && $actor->hasAnyRole(['admin', 'superadmin']), 403);
        $record = Cache::get($this->key($id));
        abort_unless(is_array($record) && $record['tenant_id'] === $actor->tenant_id && $record['actor_id'] === $actor->id, 404);

        return $record;
    }

    private function activeTenant(User $actor): Tenant
    {
        PbxMode::requireLocalManagement();
        abort_unless($actor->tenant_id !== null && $actor->hasAnyRole(['admin', 'superadmin']), 403);
        return Tenant::query()->where('status', 'active')->findOrFail($actor->tenant_id);
    }

    private function withSwitch(Tenant $tenant, Closure $action): array
    {
        $result = Cache::lock('pbx:transfer:'.$tenant->id, 60)->get(function () use ($tenant, $action) {
            abort_unless($this->switch->connect(), 503, __('consultation.switch_unavailable'));
            try {
                return $action($tenant, $tenant->sipDomain());
            } finally {
                $this->switch->disconnect();
            }
        });
        abort_if($result === false, 409, __('consultation.already_started'));

        return $result;
    }

    private function key(string $id): string
    {
        return 'pbx:consultation:'.$id;
    }
}
