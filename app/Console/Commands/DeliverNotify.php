<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Mobile\ManagementScope;
use App\Services\Notifications\NotifyAdapter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeliverNotify extends Command
{
    protected $signature = 'nexvary:notify:deliver';

    protected $description = 'Forward committed device notices without exposing message contents';

    public function handle(NotifyAdapter $api): int
    {
        if (! config('notify.enabled')) {
            return self::SUCCESS;
        }
        if (DB::transactionLevel() !== 0) {
            return self::FAILURE;
        }
        $table = DB::table('device_outbox');
        $due = (clone $table)->whereIn('notify_state', ['QUEUED', 'SENDING'])->where('notify_due', '<=', now());
        foreach ((clone $due)->orderBy('notify_due')->limit(50)->get() as $event) {
            $attempt = $event->notify_attempts + 1;
            $key = (clone $table)->where('id', $event->id);
            if (! (clone $due)->where('id', $event->id)->where('notify_attempts', $event->notify_attempts)
                ->update(['notify_state' => 'SENDING', 'notify_attempts' => $attempt, 'notify_due' => now()->addMinute()])) {
                continue;
            }
            $claim = $key->where('notify_attempts', $attempt)->where('notify_state', 'SENDING');
            $row = DB::table('device_outbox as o')->join('device_subscriptions as d', 'd.id', '=', 'o.subscription_id')
                ->where('o.id', $event->id)->where('d.enabled', true)->whereIn('o.state', ['pending', 'offered'])
                ->select('d.tenant_id', 'd.token_id', 'd.user_id', 'd.topic', 'o.event_id', 'o.kind')->first();
            if ($attempt > 4 || $event->created_at <= now()->subMinutes(15)->toDateTimeString()) {
                $claim->update(['notify_state' => 'EXPIRED']);

                continue;
            }
            if (! $row || ! $this->authorized($row)) {
                $claim->update(['notify_state' => 'SUPPRESSED']);

                continue;
            }
            try {
                $id = $api->send($row);
            } catch (Throwable) {
                $claim->update(['notify_state' => $attempt >= 4 ? 'FAILED' : 'QUEUED',
                    'notify_due' => now()->addSeconds(30 * (2 ** ($attempt - 1)))]);

                continue;
            }
            $claim->update(['notify_state' => 'EVENT_ACCEPTED', 'notify_id' => $id, 'notify_due' => null]);
        }

        return self::SUCCESS;
    }

    private function authorized(object $row): bool
    {
        $owner = User::where('tenant_id', $row->tenant_id)->where('active', true)->find($row->user_id);
        $token = $owner?->tokens()->whereKey($row->token_id)->first();
        $scope = ManagementScope::tryFrom($row->topic);

        return $scope && $token
            && ($scope !== ManagementScope::Fax || (($tenant = \App\Models\Tenant::find($row->tenant_id)) && \App\Services\PBX\FaxUsage::allows($tenant, $owner->id, 'receive'))) && (! $token->expires_at || $token->expires_at->isFuture())
            && $owner->tenantAccessGeneration() === (int) $token->tenant_access_generation
            && in_array($scope, ManagementScope::consoleScopes($owner), true)
            && in_array('mobile', $token->abilities, true) && in_array($scope->ability(),$token->abilities,true);
    }
}
