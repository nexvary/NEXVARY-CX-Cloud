<?php

namespace App\Services\PBX;

use App\Models\PbxFaxInbox;
use App\Models\PbxFaxJob;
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
        return FaxUsage::allows($tenant, $user->id, 'receive') && FaxUsage::includes($tenant, $user->id, $inbox->id)
            && $tenant->isActive() && $inbox->enabled && $inbox->tenant_id === $tenant->id && ($user->tenant_id === $tenant->id || $user->nativeOwnerLogin() !== null)
            && $user->active && $user->deleted_at === null
            && $this->address($user) !== null && $user->hasAnyRole(['admin', 'superadmin']);
    }

    public function enabled(PbxFaxInbox $inbox, User $user): bool
    {
        return $this->preference($inbox, $user)->where('recipient_fingerprint', $this->fingerprint($user))->exists();
    }

    public function securePdf(): bool
    {
        return $this->available() && app(FaxPdf::class)->available()
            && ((app()->environment('testing') && config('mail.default') === 'array')
                || config('mail.mailers.smtp.scheme') === 'smtps' || config('mail.mailers.smtp.require_tls') === true);
    }

    public function attaches(PbxFaxInbox $inbox, User $user): bool
    {
        return $this->preference($inbox, $user)->where('recipient_fingerprint', $this->fingerprint($user))
            ->whereNotNull('pdf_enabled_at')->exists();
    }

    public function reportRecipient(Tenant $tenant, User $user): ?string
    {
        $address = $this->address($user);
        if (!FaxUsage::allows($tenant, $user->id, 'receive') || !$address || !$this->available() || !$tenant->isActive() || !$user->active || $user->deleted_at !== null
            || ($user->tenant_id !== $tenant->id && $user->nativeOwnerLogin() === null)
            || !$user->hasAnyRole(['admin', 'superadmin'])) {
            return null;
        }

        return $address;
    }

    public function reportToken(User $user, string $address): string
    {
        return $this->fingerprint($user, $address);
    }

    public function setEnabled(Tenant $tenant, PbxFaxInbox $inbox, User $user, bool $enabled, bool $pdf = false): void
    {
        abort_unless(($user->tenant_id === $tenant->id || $user->nativeOwnerLogin() !== null) && $inbox->tenant_id === $tenant->id, 403);
        if (!$enabled) {
            $this->preference($inbox, $user)->delete();

            return;
        }
        abort_unless($this->eligible($tenant, $inbox, $user), 403);
        abort_unless($this->available(), 503, __('fax.email_unavailable'));
        abort_if($pdf && !$this->securePdf(), 409, __('fax.pdf_unavailable'));
        if (!$this->enabled($inbox, $user)) {
            DB::table('fax_email_preferences')->upsert([[
                'user_id' => $user->id, 'inbox_id' => $inbox->id,
                'recipient_fingerprint' => $this->fingerprint($user), 'enabled_at' => now(), 'pdf_enabled_at' => $pdf ? now() : null,
            ]], ['user_id', 'inbox_id'], ['recipient_fingerprint', 'enabled_at', 'pdf_enabled_at']);
        } elseif ($pdf !== $this->attaches($inbox, $user)) {
            $this->preference($inbox, $user)->where('recipient_fingerprint', $this->fingerprint($user))
                ->update(['pdf_enabled_at' => $pdf ? now() : null]);
        }
    }

    public function dispatch(): array
    {
        $counts = ['sent' => 0, 'failed' => 0];
        if (!$this->available()) {
            return $counts;
        }

        foreach (DB::table('pbx_fax_jobs')->whereNotNull('report_fingerprint')->whereIn('state', ['delivered', 'failed'])
            ->orderBy('updated_at')->limit(20)->get(['id', 'tenant_id', 'actor_id', 'state', 'report_fingerprint']) as $job) {
            $claim = PbxFaxJob::forTenant($job->tenant_id)->whereKey($job->id)->where('state', $job->state)
                ->where('report_fingerprint', $job->report_fingerprint);
            if (!$claim->toBase()->update(['report_fingerprint' => null])) {
                continue;
            }
            $user = $job->actor_id ? User::find($job->actor_id) : null;
            $tenant = Tenant::find($job->tenant_id);
            $address = $user && $tenant ? $this->reportRecipient($tenant, $user) : null;
            if (!$address || !hash_equals($job->report_fingerprint, $this->fingerprint($user, $address))) {
                continue;
            }
            $ar = $user->locale === 'ar';
            $body = $job->state === 'delivered' ? ($ar ? 'اكتمل إرسال الفاكس.' : 'Fax delivered.')
                : ($ar ? 'فشل إرسال الفاكس.' : 'Fax delivery failed.');
            try {
                $mail = Mail::raw($body.' '.$job->id, fn (Message $m) => $m->to($address)->subject($ar ? 'تقرير الفاكس' : 'Fax report'));
                $counts[$mail === null ? 'failed' : 'sent']++;
            } catch (TransportExceptionInterface|RuntimeException) {
                $counts['failed']++;
            }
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
                app(\App\Services\Notifications\DeviceOutbox::class)->publish($activeTenant->id, $current->id, 'fax_received', $id);
                $state = $this->send($current, $id, $address, $activeInbox, $preference);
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

    private function send(User $user, string $receiptId, string $address, PbxFaxInbox $inbox, object $preference): ?string
    {
        $ledger = DB::table('fax_email_deliveries');
        $claim = ['user_id' => $user->id, 'receipt_id' => $receiptId];
        if (!$ledger->insertOrIgnore($claim + ['state' => 'claimed', 'attempted_at' => now()])) {
            return null;
        }
        $locale = $user->locale === 'ar' ? 'ar' : 'en';
        $pdf = null;
        try {
            if ($preference->pdf_enabled_at && $this->securePdf()) {
                $receipt = PbxFaxReceipt::forTenant($inbox->tenant_id)->where('inbox_id', $inbox->id)
                    ->where('created_at', '>', $preference->pdf_enabled_at)->find($receiptId);
                if ($receipt) {
                    $pdf = app(FaxPdf::class)->convert(app(FaxInbox::class)->download($receipt, $user));
                }
            }
            if ($pdf) {
                $current = User::find($user->id);
                $tenant = Tenant::find($inbox->tenant_id);
                $box = PbxFaxInbox::forTenant($inbox->tenant_id)->find($inbox->id);
                if (!$current || !$tenant || !$box || !$this->eligible($tenant, $box, $current)
                    || $address !== $this->address($current)
                    || !hash_equals($preference->recipient_fingerprint, $this->fingerprint($current, $address))) {
                    throw new RuntimeException('Fax recipient changed.');
                }
            }
            if ($pdf && !$this->preference($inbox, $user)->where('id', $preference->id)
                ->where('recipient_fingerprint', $preference->recipient_fingerprint)
                ->where('pdf_enabled_at', $preference->pdf_enabled_at)->exists()) {
                throw new RuntimeException('Fax attachment permission changed.');
            }
            $mail = Mail::raw(__('fax.email_body', [], $locale), function (Message $message) use ($address, $locale, $pdf) {
                $message->to($address)->subject(__('fax.email_subject', [], $locale));
                if ($pdf) {
                    $message->attach($pdf, ['as' => 'fax.pdf', 'mime' => 'application/pdf']);
                }
            });
            $state = $mail === null ? 'failed' : 'sent';
        } catch (TransportExceptionInterface|RuntimeException) {
            $state = 'failed';
        } finally {
            if ($pdf !== null) {
                @unlink($pdf);
            }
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
