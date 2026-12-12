<?php

namespace App\Services\SMS;

use App\Models\Contact;
use App\Models\Scopes\TenantScope;
use App\Models\SmsConversation;
use App\Models\SmsMessage;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SmsDispatchService
{
    private const MAX_ATTEMPTS = 5;
    private const CLAIM_TTL_SECONDS = 60;

    public function sendableDids(User $user): Builder
    {
        $query = DB::table('dids')->where('enabled', true)->where('sms_enabled', true)
            ->whereIn('tenant_id', Tenant::query()->where('status', 'active')->select('id'));
        if ($user->tenant_id !== null) {
            return $query->where('tenant_id', $user->tenant_id);
        }

        return $user->isPlatformAdministrator() ? $query : $query->whereRaw('1 = 0');
    }

    public function enqueue(User $actor, string $from, string $to, string $body, string $dispatchId, string $tenantId, ?SmsConversation $thread = null, ?int $confirmed = null, bool $brand = false): SmsConversation
    {
        if (SmsSegments::estimate($body)['parts'] > SmsSegments::LIMIT) {
            throw ValidationException::withMessages(['body' => 'sms.too_many_parts']);
        }

        return DB::transaction(function () use ($actor, $from, $to, $body, $dispatchId, $tenantId, $thread, $confirmed, $brand) {
            $did = $this->sendableDids($actor)->where('tenant_id', $tenantId)->where('number', $from)->first(['tenant_id']);
            if (!$did || ($thread && $thread->tenant_id !== $did->tenant_id)) {
                throw ValidationException::withMessages([$thread ? 'body' : 'from' => 'Choose an available sender.']);
            }

            $tenant = Tenant::query()->whereKey($did->tenant_id)->where('status', 'active')->lockForUpdate()->first(['id']);
            if (!$tenant) {
                throw ValidationException::withMessages([$thread ? 'body' : 'from' => 'Choose an available sender.']);
            }

            $conversation = $thread ?? SmsConversation::withoutGlobalScope(TenantScope::class)->firstOrCreate(
                ['did_number' => $from, 'contact_number' => $to],
                ['tenant_id' => $did->tenant_id, 'status' => 'open'],
            );
            if ($conversation->tenant_id !== $did->tenant_id) {
                throw ValidationException::withMessages(['from' => 'Choose an available sender.']);
            }

            $conversation = SmsConversation::withoutGlobalScope(TenantScope::class)->lockForUpdate()->findOrFail($conversation->id);
            if ($brand && SmsConversation::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenantId)
                ->where('contact_number', $to)->whereNotNull('opted_out_at')->exists()) {
                throw ValidationException::withMessages(['body' => 'sms.policy_blocked']);
            }
            if ($conversation->opted_out_at !== null) {
                throw ValidationException::withMessages(['body' => 'This recipient opted out.']);
            }
            $message = SmsMessage::query()->createOrFirst(
                ['sent_by' => $actor->id, 'dispatch_id' => $dispatchId],
                ['conversation_id' => $conversation->id, 'body' => $body, 'direction' => 'outbound', 'status' => 'queued',
                    'sender_id' => $brand ? 'NEXVARY' : null, 'dispatch_due_at' => now()],
            );
            if ($message->conversation_id !== $conversation->id || $message->body !== $body || $message->sender_id !== ($brand ? 'NEXVARY' : null)) {
                throw ValidationException::withMessages(['body' => 'This request was already used for a different message.']);
            }
            if ($message->wasRecentlyCreated) {
                $this->enforceRate($tenant->id);
                $binding = TenantMessaging::forTenant($tenant->id)->reserve($from, $to, SmsSegments::estimate($body)['parts'], $confirmed, $brand);
                if ($binding !== null) {
                    $message->update(['dispatch_provider' => $binding]);
                }
                $conversation->update([
                    'last_message_at' => now(),
                    'contact_id' => $conversation->contact_id ?? Contact::uniqueIdForPhone($tenant->id, $to),
                ]);
            }

            return $conversation;
        });
    }

    private function enforceRate(string $tenantId): void
    {
        $limit = config('nexvary.telnyx.sms_per_tenant_minute');
        $attempts = SmsMessage::query()->where('direction', 'outbound')->whereNotNull('dispatch_id')
            ->where('created_at', '>', now()->subMinute())
            ->whereHas('conversation', fn ($query) => $query->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenantId))
            ->count();
        if ($attempts > $limit) {
            throw ValidationException::withMessages(['body' => 'sms.rate_limited']);
        }
    }

    public function applyConsent(SmsConversation $conversation, string $body, mixed $occurredAt): void
    {
        $keyword = strtoupper(trim($body));
        $optOut = in_array($keyword, ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT'], true);
        if (!$optOut && !in_array($keyword, ['START', 'UNSTOP'], true)) {
            return;
        }

        $time = null;
        if (is_string($occurredAt)
            && preg_match('~\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z~', $occurredAt)) {
            try {
                $parsed = CarbonImmutable::parse($occurredAt)->utc();
                if (!$parsed->isFuture()) {
                    $time = $parsed->startOfSecond();
                }
            } catch (\InvalidArgumentException) {
                // An undated stop can still revoke consent.
            }
        }
        if (!$optOut && $time === null) {
            return;
        }
        $time ??= now()->toImmutable()->startOfSecond();

        $current = SmsConversation::withoutGlobalScope(TenantScope::class)->lockForUpdate()->findOrFail($conversation->id);
        if ($current->consent_updated_at && ($time->lt($current->consent_updated_at)
            || (!$optOut && $time->equalTo($current->consent_updated_at)))) {
            return;
        }
        $current->update(['opted_out_at' => $optOut ? $time : null, 'consent_updated_at' => $time]);
        if ($optOut) {
            $current->messages()->where('direction', 'outbound')->where('status', 'queued')->update([
                'status' => 'failed', 'error_message' => 'The recipient opted out.',
                'dispatch_claim' => null, 'dispatch_due_at' => null,
            ]);
        }
    }

    public function dispatchDue(): void
    {
        $ids = SmsMessage::query()->whereNotNull('dispatch_id')
            ->whereIn('status', ['queued', 'sending'])->where('dispatch_due_at', '<=', now())
            ->orderBy('dispatch_due_at')->orderBy('id')->limit(25)->pluck('id');

        foreach ($ids as $id) {
            $message = $this->claim($id);
            if ($message) {
                $this->deliver($message);
            }
        }
    }

    private function claim(string $id): ?SmsMessage
    {
        return DB::transaction(function () use ($id) {
            $message = SmsMessage::query()->lockForUpdate()->find($id);
            if (!$message || !in_array($message->status, ['queued', 'sending'], true) || $message->dispatch_due_at?->isFuture()) {
                return null;
            }
            // An expired lease with a bound provider can include a completed POST.
            // An old worker can also leave an ambiguous retry in the queue.
            // Pending marks a reservation before any POST. Limited marks a refusal.
            if (($message->dispatch_provider !== null && !str_starts_with($message->dispatch_provider, 'limited:')
                && !str_starts_with($message->dispatch_provider, 'pending:'))
                || $message->dispatch_attempts >= self::MAX_ATTEMPTS
                || ($message->dispatch_attempts > 0 && $message->created_at->lt(now()->subHours(23)))) {
                $message->update(['status' => 'unconfirmed', 'dispatch_claim' => null, 'dispatch_due_at' => null]);

                return null;
            }

            $message->update([
                'status' => 'sending', 'dispatch_claim' => (string) Str::uuid(),
                'dispatch_attempts' => $message->dispatch_attempts + 1,
                'dispatch_due_at' => now()->addSeconds(self::CLAIM_TTL_SECONDS),
            ]);

            return $message;
        });
    }

    private function deliver(SmsMessage $message): void
    {
        $actor = User::query()->find($message->sent_by);
        $conversation = SmsConversation::withoutGlobalScope(TenantScope::class)->find($message->conversation_id);
        if ($actor?->tenantAccessGeneration() === null || !$conversation
            || !Tenant::query()->whereKey($conversation->tenant_id)->where('status', 'active')->exists()
            || !$this->sendableDids($actor)->where('number', $conversation->did_number)
                ->where('tenant_id', $conversation->tenant_id)->exists()) {
            $this->finish($message, ['status' => 'failed', 'error_message' => 'The sender is no longer available.']);

            return;
        }

        if ($conversation->opted_out_at !== null) {
            $this->finish($message, ['status' => 'failed', 'error_message' => 'The recipient opted out.']);

            return;
        }

        try {
            $account = TenantMessaging::forTenant($conversation->tenant_id);
            if ($message->sender_id !== null && ($message->sender_id !== 'NEXVARY'
                || $account->brandRate($conversation->contact_number) === null
                || SmsConversation::withoutGlobalScope(TenantScope::class)->where('tenant_id', $conversation->tenant_id)
                    ->where('contact_number', $conversation->contact_number)->whereNotNull('opted_out_at')->exists())) {
                $this->finish($message, ['status' => 'failed', 'error_message' => 'Brand sender unavailable.']);

                return;
            }
            $provider = $account->provider();
            $profile = $account->profile();
            if ($profile === '') {
                $profile = null;
            }
            if ($profile !== null && (!is_string($profile) || !Str::isUuid($profile))) {
                $this->finish($message, ['status' => $message->dispatch_provider === null ? 'failed' : 'unconfirmed',
                    'error_message' => 'Messaging configuration is unavailable.']);

                return;
            }
            $scope = $account->scope($provider->dispatchScope($profile));
            $binding = $message->dispatch_provider;
            if (($binding === null && $account->senders() !== null)
                || ($binding !== null && !hash_equals($binding, $this->limitedScope($scope))
                    && !hash_equals($binding, 'pending:'.base64_encode(hex2bin($scope))))) {
                $this->finish($message, ['status' => 'unconfirmed']);

                return;
            }
            $bound = SmsMessage::query()->whereKey($message->id)->where('dispatch_claim', $message->dispatch_claim)
                ->where('status', 'sending')->update(['dispatch_provider' => $scope]);
            if (!$bound) {
                return;
            }
            $result = $provider->sendSms(
                from: $message->sender_id ?? $conversation->did_number,
                to: $conversation->contact_number,
                text: $message->body,
                messagingProfileId: $profile,
                idempotencyKey: $message->id,
            );
        } catch (ConnectionException) {
            $this->finish($message, ['status' => 'unconfirmed']);

            return;
        } catch (DecryptException) {
            $this->finish($message, ['status' => 'failed', 'error_message' => 'Messaging configuration is unavailable.']);

            return;
        }

        if ($result['success'] && is_string($result['message_id']) && $result['message_id'] !== '') {
            $this->finish($message, [
                'status' => 'sent', 'telnyx_message_id' => $result['message_id'], 'sent_at' => now(),
                'cost' => isset($result['cost']['amount']) ? (float) $result['cost']['amount'] : null,
                'error_message' => null,
            ]);
        } elseif ($result['http_status'] === 429 && $result['message_id'] === null) {
            $this->retry($message, $scope, $result['retry_after']);
        } elseif ($result['success'] || $result['message_id'] !== null || $result['http_status'] < 400
            || in_array($result['http_status'], [408, 409], true) || $result['http_status'] >= 500) {
            $this->finish($message, ['status' => 'unconfirmed']);
        } else {
            $this->finish($message, ['status' => 'failed', 'error_message' => 'The messaging provider declined the request.']);
        }
    }

    private function limitedScope(string $scope): string
    {
        // Preserve all 256 bits of the scope inside the existing 64-character column.
        return 'limited:'.base64_encode(hex2bin($scope));
    }

    private function retry(SmsMessage $message, string $scope, ?int $retryAfter = null): void
    {
        if ($message->dispatch_attempts >= self::MAX_ATTEMPTS) {
            $this->finish($message, ['status' => 'unconfirmed']);

            return;
        }

        $delay = max($retryAfter ?? 0, 30 * (2 ** ($message->dispatch_attempts - 1)));
        $this->finish($message, [
            'status' => 'queued', 'dispatch_provider' => $this->limitedScope($scope),
            'dispatch_due_at' => now()->addSeconds($delay),
        ]);
    }

    private function finish(SmsMessage $message, array $values): void
    {
        SmsMessage::query()->whereKey($message->id)->where('dispatch_claim', $message->dispatch_claim)
            ->where('status', 'sending')->update($values + ['dispatch_claim' => null, 'dispatch_due_at' => null]);
    }
}
