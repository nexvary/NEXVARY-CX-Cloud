<?php

namespace App\Http\Controllers\Billing;

use App\Models\BillingAccount;
use App\Services\Billing\BillingAlerts;
use App\Services\Mobile\ManagementScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LowBalanceDeliveryController
{
    // Pull protocol for an authenticated installation. A claim carries no amount
    // and cannot be redeemed by another device. Every transition reauthorizes.
    public function claim(Request $request, string $account): JsonResponse
    {
        return $this->transition($request, $account, null, 'claim');
    }

    public function receive(Request $request, string $account, string $lease): JsonResponse
    {
        return $this->transition($request, $account, $lease, 'receive');
    }

    public function result(Request $request, string $account, string $lease): JsonResponse
    {
        $data = $request->validate(['state' => ['required', 'string', 'in:acknowledged,failed']]);

        return $this->transition($request, $account, $lease, $data['state']);
    }

    private function transition(Request $request, string $id, ?string $lease, string $action): JsonResponse
    {
        $actor = $request->user();
        // A platform owner's transient tenant selection is not a device subscription.
        abort_if(!$actor->tenant_id || $request->hasHeader('X-CX-Organization'), 403);
        $payload = DB::transaction(function () use ($actor, $id, $lease, $action) {
            // Same serialization order as threshold evaluation and balance posting.
            $account = BillingAccount::forTenant($actor->tenant_id)->lockForUpdate()->findOrFail($id);
            abort_unless($actor->currentAccessToken() instanceof \Laravel\Sanctum\PersonalAccessToken, 403);
            $token = $actor->tokens()->whereKey($actor->currentAccessToken()->getKey())->sharedLock()->first();
            $owner = $actor->fresh();
            abort_unless($owner && $owner->active && !$owner->deleted_at && $owner->tenant_id === $account->tenant_id && $owner->mfa_enabled
                && $owner->hasAnyRole(['admin', 'superadmin']) && $token
                && $owner->tenantAccessGeneration() === (int) $token->tenant_access_generation
                && (!$token->expires_at || $token->expires_at->isFuture())
                && in_array('mobile', $token->abilities ?? [], true)
                && in_array(ManagementScope::Billing->ability(), $token->abilities ?? [], true), 403);

            $alert = app(BillingAlerts::class)->forAccount($account)->where('kind', 'low')
                ->whereNull('resolved_at')->where('currency', $account->currency)->first();
            if (!$account->enabled || !$alert || $account->alert_currency !== $account->currency
                || $account->low_threshold === null || bccomp($account->low_threshold, $alert->threshold, 6) !== 0
                || bccomp($account->balance, $account->low_threshold, 6) > 0) {
                abort_if($lease !== null, 404);

                return ['lease' => null];
            }

            $key = ['tenant_id' => $account->tenant_id, 'alert_id' => $alert->id,
                'user_id' => $owner->id, 'token_id' => $token->getKey()];
            $records = DB::table('billing_alert_receipts')->where($key);
            $last = (clone $records)->orderByDesc('attempt')->first();
            $now = now();
            $expired = $last && $last->expires_at <= $now->toDateTimeString();
            if ($action === 'claim') {
                if ($expired && in_array($last->state, ['claimed', 'offered'], true)) {
                    (clone $records)->where('id', $last->id)->update(['state' => 'expired', 'updated_at' => $now]);
                }
                if ($last && ($last->state === 'acknowledged' || !$expired || $last->attempt >= 3)) {
                    return ['lease' => null];
                }
                $receipt = (string) Str::uuid();
                DB::table('billing_alert_receipts')->insert($key + ['id' => $receipt, 'state' => 'claimed',
                    'attempt' => ($last->attempt ?? 0) + 1, 'created_at' => $now, 'updated_at' => $now,
                    'expires_at' => $now->copy()->addMinute()]);

                return ['lease' => $receipt];
            }

            abort_unless($last && $lease === $last->id, 404);
            if ($action === $last->state) {
                return ['state' => $action];
            }
            abort_if($expired, 409);
            $target = $action === 'receive' ? 'offered' : $action;
            abort_unless($last->state === ($target === 'offered' ? 'claimed' : 'offered'), 409);
            $records->where('id', $lease)->update(['state' => $target, 'updated_at' => $now]);

            // A stable event key deduplicates a lost acknowledgement on the receiver.
            return $target === 'offered'
                ? ['event' => $alert->id, 'kind' => 'low_balance']
                : ['state' => $target];
        }, 3);

        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }
}
