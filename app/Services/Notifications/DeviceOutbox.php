<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Services\Mobile\ManagementScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

final class DeviceOutbox
{
    public function __construct(private NotificationProvider $provider = new LocalInbox) {}

    public function publish(string $tenant, ?string $recipient, string $kind, string $source): void
    {
        $topic = match ($kind) {
            'low_balance','balance_restored','balance_exhausted' => 'billing',
            'voicemail_new' => 'voicemail',
            'fax_received','fax_delivered','fax_failed','fax_uncertain','fax_partial' => 'fax',
        };
        if ($topic !== 'billing' && ! $recipient) {
            throw new \LogicException('Recipient required');
        }
        try {
            DB::transaction(function () use ($tenant, $topic, $recipient, $kind, $source) {
                $subscriptions = DB::table('device_subscriptions')->where('tenant_id', $tenant)
                    ->where('topic', $topic)->where('enabled', true)
                    ->when($recipient, fn ($q) => $q->where('user_id', $recipient))
                    ->whereIn('token_id', DB::table('personal_access_tokens')->select('id'))
                    ->orderBy('id')->sharedLock()->get();
                foreach ($subscriptions as $device) {
                    $now = now();
                    DB::table('device_outbox')->insertOrIgnore([
                        'id' => (string) Str::uuid(), 'subscription_id' => $device->id,
                        'event_id' => hash('sha256', $tenant.'|'.$kind.'|'.$source),
                        'notify_state' => config('notify.enabled') && isset(NotifyAdapter::TYPES[$kind]) ? 'QUEUED' : null,
                        'notify_due' => config('notify.enabled') && isset(NotifyAdapter::TYPES[$kind]) ? $now : null,
                        'kind' => $kind, 'state' => 'pending', 'available_at' => $now,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            });
        } catch (QueryException) {
            // The nested transaction rolls back this optional side effect only.
            logger()->warning('Local device notification unavailable');
        }
    }

    public function closeLowBalance(string $tenant, string $alert): void
    {
        DB::table('device_outbox')->whereIn('event_id', [hash('sha256', $tenant.'|low_balance|'.$alert), hash('sha256', $tenant.'|balance_exhausted|'.$alert)])
            ->whereIn('subscription_id', DB::table('device_subscriptions')->where('tenant_id', $tenant)
                ->where('topic', 'billing')->select('id'))
            ->whereIn('state', ['pending', 'offered'])->update(['state' => 'resolved', 'updated_at' => now()]);
    }

    // Called in the transaction that deletes the authenticated installation.
    public function revokeInstallation(User $user, int $token): void
    {
        $devices = DB::table('device_subscriptions')->where('token_id', $token)
            ->where('tenant_id', $user->tenant_id)->where('user_id', $user->id);
        $devices->update(['enabled' => false, 'updated_at' => now()]);
        DB::table('device_outbox')->whereIn('subscription_id', $devices->select('id'))
            ->whereIn('state', ['pending', 'offered'])->update(['state' => 'revoked', 'updated_at' => now()]);
    }

    public function transition(User $actor, ManagementScope $scope, string $action, ?string $event): array
    {
        return DB::transaction(function () use ($actor, $scope, $action, $event) {
            $user = $actor->fresh();
            $access = $actor->currentAccessToken();
            abort_unless($user && $user->active && $user->tenant_id && $user->tenant_id === $actor->tenant_id
                && $access instanceof PersonalAccessToken && in_array($scope, ManagementScope::consoleScopes($user), true), 403);
            $token = $user->tokens()->whereKey($access->getKey())->lockForUpdate()->first();
            abort_unless($token && $user->tenantAccessGeneration() === (int) $token->tenant_access_generation
                && (! $token->expires_at || $token->expires_at->isFuture())
                && in_array('mobile', $token->abilities ?? [], true)
                && in_array($scope->ability(), $token->abilities ?? [], true), 403);
            $key = ['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'token_id' => $token->id, 'topic' => $scope->value];
            $subscriptions = DB::table('device_subscriptions')->where($key);
            $now = now();
            if ($action === 'subscribe') {
                (clone $subscriptions)->insertOrIgnore($key + ['id' => (string) Str::uuid(), 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
            $device = (clone $subscriptions)->lockForUpdate()->first();
            abort_unless($device, 404);
            $queue = DB::table('device_outbox')->where('subscription_id', $device->id);
            if (in_array($action, ['subscribe', 'revoke'], true)) {
                $enabled = $action === 'subscribe';
                $subscriptions->update(['enabled' => $enabled, 'updated_at' => $now]);
                if (! $enabled) {
                    $queue->whereIn('state', ['pending', 'offered'])->update(['state' => 'revoked', 'updated_at' => $now]);
                }
                $this->audit($user, $device->id, $action);

                return ['enabled' => $enabled];
            }
            abort_unless($device->enabled, 403);
            if ($action === 'ack') {
                $row = $queue->where('event_id', $event)->lockForUpdate()->first();
                abort_unless($row && in_array($row->state, ['offered', 'acknowledged'], true), 404);
                if ($row->state !== 'acknowledged') {
                    $queue->update(['state' => 'acknowledged', 'updated_at' => $now]);
                    $this->audit($user, $row->id, 'ack');
                }

                return ['state' => 'acknowledged'];
            }
            $due = $queue->whereNotIn('kind', ['balance_restored', 'balance_exhausted'])->whereIn('state', ['pending', 'offered'])->where('available_at', '<=', $now);
            (clone $due)->where('attempts', '>=', 4)->update(['state' => 'expired', 'updated_at' => $now]);
            $row = $due->orderBy('created_at')->orderBy('id')->lockForUpdate()->first();
            if (! $row) {
                return ['event' => null];
            }
            $due->where('id', $row->id)->update(['state' => 'offered', 'attempts' => $row->attempts + 1,
                'available_at' => $now->copy()->addSeconds(30 * (2 ** $row->attempts)), 'updated_at' => $now]);
            $this->audit($user, $row->id, 'offer');

            return $this->provider->envelope($row->event_id, $row->kind);
        }, 3);
    }

    private function audit(User $user, string $id, string $action): void
    {
        DB::table('audit_logs')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $user->tenant_id,
            'user_id' => $user->id, 'action' => 'notification.'.$action, 'new_values' => json_encode(['reference' => $id], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now()]);
    }
}
