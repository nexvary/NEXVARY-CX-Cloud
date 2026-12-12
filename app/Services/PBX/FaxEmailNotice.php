<?php

namespace App\Services\PBX;

use App\Models\PbxFaxInbox;
use App\Models\PbxFaxReceipt;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Mail\OwnerMailbox;
use Illuminate\Database\Query\Builder;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class FaxEmailNotice
{
    public function available(): bool
    {
        return config('nexvary.freeswitch.fax_email_enabled') && !PbxMode::fusionPbx()
            && is_string(config('app.key')) && config('app.key') !== ''
            && (config('mail.default') === 'smtp'
                || (app()->environment('testing') && config('mail.default') === 'array'));
    }

    public function eligible(Tenant $tenant, PbxFaxInbox $inbox, User $user): bool
    {
        return $tenant->isActive() && $inbox->enabled && $inbox->tenant_id === $tenant->id && ($user->tenant_id === $tenant->id || $user->nativeOwnerLogin() !== null)
            && $user->active && $user->deleted_at === null
            && $this->address($user) !== null && $user->hasAnyRole(['admin', 'superadmin']);
    }

    public function enabled(PbxFaxInbox $inbox, User $user): bool
    {
        return $this->preference($inbox, $user)->where('recipient_fingerprint', $this->fingerprint($user))->exists();
    }

    public function setEnabled(Tenant $tenant, PbxFaxInbox $inbox, User $user, bool $enabled): void
    {
        abort_unless(($user->tenant_id === $tenant->id || $user->nativeOwnerLogin() !== null) && $inbox->tenant_id === $tenant->id, 403);
        if (!$enabled) {
            $this->preference($inbox, $user)->delete();

            return;
        }
        abort_unless($this->eligible($tenant, $inbox, $user), 403);
        abort_unless($this->available(), 503, __('fax.email_unavailable'));
        if (!$this->enabled($inbox, $user)) {
            DB::table('fax_email_preferences')->upsert([[
                'user_id' => $user->id, 'inbox_id' => $inbox->id,
                'recipient_fingerprint' => $this->fingerprint($user), 'enabled_at' => now(),
            ]], ['user_id', 'inbox_id'], ['recipient_fingerprint', 'enabled_at']);
        }
    }

    public function dispatch(): array
    {
        $counts = ['sent' => 0, 'failed' => 0];
        if (!$this->available()) {
            return $counts;
        }

        DB::table('fax_email_deliveries')->where('attempted_at', '<', now()->subDays(14))->delete();
        foreach (DB::table('fax_email_preferences')->lazyById() as $preference) {
            $user = User::find($preference->user_id);
            $tenantId = $user?->nativeOwnerLogin() !== null
                ? DB::table('pbx_fax_inboxes')->where('id', $preference->inbox_id)->value('tenant_id')
                : $user?->tenant_id;
            $tenant = $tenantId ? Tenant::find($tenantId) : null;
            $inbox = $tenant ? PbxFaxInbox::forTenant($tenant->id)->find($preference->inbox_id) : null;
            if (!$tenant || !$inbox || !$this->eligible($tenant, $inbox, $user)
                || !hash_equals($preference->recipient_fingerprint, $this->fingerprint($user))) {
                continue;
            }

            $receipts = PbxFaxReceipt::forTenant($tenant->id)->where('inbox_id', $inbox->id)->where('received', true)
                ->where('created_at', '>', $preference->enabled_at)->where('created_at', '>=', now()->subDays(7))
                ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('fax_email_deliveries')
                    ->whereColumn('fax_email_deliveries.receipt_id', 'pbx_fax_receipts.id')->where('user_id', $user->id))
                ->orderBy('created_at')->orderBy('id')->limit(50)->pluck('id');
            foreach ($receipts as $id) {
                $current = User::find($user->id);
                $activeTenant = Tenant::find($tenant->id);
                $activeInbox = $activeTenant ? PbxFaxInbox::forTenant($activeTenant->id)->find($inbox->id) : null;
                if (!$current || !$activeTenant || !$activeInbox || !$this->eligible($activeTenant, $activeInbox, $current)
                    || !$this->preference($activeInbox, $current)->where('id', $preference->id)->where('enabled_at', $preference->enabled_at)
                        ->where('recipient_fingerprint', $this->fingerprint($current))->exists()) {
                    break;
                }

                $address = $this->address($current);
                if (!$address || !hash_equals($preference->recipient_fingerprint, $this->fingerprint($current, $address))) {
                    break;
                }
                $state = $this->send($current, $id, $address);
                if ($state !== null) {
                    $counts[$state]++;
                }
                if ($counts['sent'] + $counts['failed'] >= 50) {
                    return $counts;
                }
            }
        }

        return $counts;
    }

    private function send(User $user, string $receiptId, string $address): ?string
    {
        $ledger = DB::table('fax_email_deliveries');
        $claim = ['user_id' => $user->id, 'receipt_id' => $receiptId];
        if (!$ledger->insertOrIgnore($claim + ['state' => 'claimed', 'attempted_at' => now()])) {
            return null;
        }
        $locale = $user->locale === 'ar' ? 'ar' : 'en';
        try {
            $mail = Mail::raw(__('fax.email_body', [], $locale), fn (Message $message) => $message
                ->to($address)->subject(__('fax.email_subject', [], $locale)));
            $state = $mail === null ? 'failed' : 'sent';
        } catch (TransportExceptionInterface|RuntimeException) {
            $state = 'failed';
        }
        $ledger->where($claim)->update(['state' => $state]);

        return $state;
    }

    private function preference(PbxFaxInbox $inbox, User $user): Builder
    {
        return DB::table('fax_email_preferences')->where('user_id', $user->id)->where('inbox_id', $inbox->id);
    }

    private function address(User $user): ?string
    {
        if ($user->nativeOwnerLogin() !== null) {
            return OwnerMailbox::recipient($user);
        }

        return $user->email_verified_at && filter_var($user->email, FILTER_VALIDATE_EMAIL) ? $user->email : null;
    }

    private function fingerprint(User $user, ?string $address = null): string
    {
        return hash_hmac('sha256', ($address ?? $this->address($user)).'|'.$user->email_verified_at?->getTimestamp(), (string) config('app.key'));
    }
}
