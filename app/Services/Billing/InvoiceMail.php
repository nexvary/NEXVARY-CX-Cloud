<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

/** Internal invoice copies. Engineering transport accepts only loopback and reserved test addresses. */
final class InvoiceMail
{
    private function admin(string $tenant, string $id): ?User
    {
        $user = User::where('tenant_id', $tenant)->where('active', true)->whereNotNull('email_verified_at')->find($id);
        return $user && $user->deleted_at === null && $user->hasRole('admin')
            && filter_var($user->email, FILTER_VALIDATE_EMAIL) && str_ends_with($user->email, '@example.test')
            ? $user : null;
    }

    private function version(Invoice $bill, User $recipient): string
    {
        return hash_hmac('sha256', json_encode([$recipient->id, $recipient->email, $recipient->email_verified_at,
            $bill->id, $bill->billing_account_id, $bill->invoice_number, $bill->period_from, $bill->period_to,
            $bill->due_date, $bill->currency, $bill->subtotal, $bill->tax, $bill->total, $bill->line_items],
            JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function invoice(string $tenant, string $id): ?Invoice
    {
        return Invoice::whereHas('account', fn ($q) => $q->forTenant($tenant)->where('enabled', true))
            ->whereIn('status', ['issued', 'paid'])->whereNotNull('due_date')->find($id);
    }

    public function enqueue(string $tenant, string $invoice, string $actor, string $recipient, ?string $resend = null): string
    {
        abort_unless(app()->environment('testing', 'local'), 403);
        return DB::transaction(function () use ($tenant, $invoice, $actor, $recipient, $resend) {
            abort_unless(Tenant::find($tenant)?->isActive() && $this->admin($tenant, $actor), 403);
            $user = $this->admin($tenant, $recipient);
            abort_unless($user, 403);
            $bill = $this->invoice($tenant, $invoice);
            abort_unless($bill, 404);
            Invoice::lockForUpdate()->findOrFail($bill->id);
            $jobs = DB::table('invoice_mail_outbox')->where('tenant_id', $tenant)
                ->where('invoice_id', $bill->id)->where('recipient_id', $user->id);
            $edition = 1;
            if ($resend !== null) {
                $parent = (clone $jobs)->whereIn('state', ['sent', 'rejected', 'revoked'])->find($resend);
                abort_unless($parent, 409);
                $edition = $parent->edition + 1;
            }
            $previous = $jobs->where('edition', $edition)->first();
            if ($previous) {
                abort_unless($previous->requested_by === $actor, 409);
                return $previous->id;
            }
            $id = (string) Str::uuid();
            DB::table('invoice_mail_outbox')->insert([
                'id' => $id, 'tenant_id' => $tenant, 'invoice_id' => $bill->id,
                'recipient_id' => $user->id, 'requested_by' => $actor, 'edition' => $edition,
                'resend_of' => $resend, 'fingerprint' => $this->version($bill, $user),
                'state' => 'queued', 'available_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return $id;
        });
    }

    private function document(Invoice $bill): string
    {
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false]));
        $rows = ['Invoice' => $bill->invoice_number, 'Start' => $bill->period_from->toDateString(),
            'End' => $bill->period_to->toDateString(), 'Due' => $bill->due_date, 'Currency' => $bill->currency,
            'Subtotal' => $bill->subtotal, 'Tax' => $bill->tax, 'Total' => $bill->total];
        // Dompdf has no Arabic shaping. Only the fixed labels are in FriBidi visual order.
        // Invoice identifiers and numbers remain escaped, left-to-right text.
        $arabic = [
            'Invoice' => 'ﺓﺭﻮﺗﺎﻔﻟﺍ', // الفاتورة
            'Start' => 'ﺔﻳﺍﺪﺒﻟﺍ', // البداية
            'End' => 'ﺔﻳﺎﻬﻨﻟﺍ', // النهاية
            'Due' => 'ﻕﺎﻘﺤﺘﺳﻻﺍ', // الاستحقاق
            'Currency' => 'ﺔﻠﻤﻌﻟﺍ', // العملة
            'Subtotal' => 'ﺔﺒﻳﺮﻀﻟﺍ ﻞﺒﻗ', // قبل الضريبة
            'Tax' => 'ﺔﺒﻳﺮﻀﻟﺍ', // الضريبة
            'Total' => 'ﻲﻟﺎﻤﺟﻹﺍ', // الإجمالي
        ];
        $html = '<h1>NEXVARY CX Cloud</h1><table style="width:100%">';
        foreach ($rows as $label => $value) {
            $html .= '<tr><td>'.$label.'</td><td>'.e($value).'</td>'
                .'<td style="text-align:right;font-family:DejaVu Sans">'.$arabic[$label].'</td></tr>';
        }
        $pdf->loadHtml($html.'</table>', 'UTF-8');
        $pdf->render();
        return $pdf->output(['compress' => 0]);
    }

    /** Drain only previously authorized copies. Never reclaim an ambiguous SMTP send. */
    public function dispatchDue(int $port): array
    {
        abort_unless(app()->environment('testing', 'local') && $port >= 1024 && $port <= 65535, 403);
        $ids = DB::table('invoice_mail_outbox')->whereIn('state', ['queued', 'retry'])
            ->where('available_at', '<=', now())->orderBy('available_at')->orderBy('id')->limit(20)->pluck('id');
        $counts = [];
        foreach ($ids as $id) {
            $state = $this->deliver($id, $port);
            $counts[$state] = ($counts[$state] ?? 0) + 1;
        }

        return $counts;
    }

    public function deliver(string $id, int $port): string
    {
        abort_unless(app()->environment('testing', 'local') && $port >= 1024 && $port <= 65535, 403);
        $job = DB::table('invoice_mail_outbox')->where('id', $id);
        // Commit the single-use claim before SMTP. An ambiguous disconnect is never auto-retried.
        if (!(clone $job)->whereIn('state', ['queued', 'retry'])->where('available_at', '<=', now())
            ->update(['state' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()])) {
            return 'idle';
        }
        $row = $job->first();
        $bill = $this->invoice($row->tenant_id, $row->invoice_id);
        $state = 'revoked';
        if ($bill) {
            $user = $this->admin($row->tenant_id, $row->recipient_id);
            if ($user && Tenant::find($row->tenant_id)?->isActive() && $this->admin($row->tenant_id, $row->requested_by)
                && hash_equals($row->fingerprint, $this->version($bill, $user))) {
                $pdf = $this->document($bill);
                // Permission or invoice contents may change while rendering a PDF.
                $bill = $this->invoice($row->tenant_id, $row->invoice_id);
                $user = $this->admin($row->tenant_id, $row->recipient_id);
                if (!$bill || !$user || !Tenant::find($row->tenant_id)?->isActive()
                    || !$this->admin($row->tenant_id, $row->requested_by)
                    || !hash_equals($row->fingerprint, $this->version($bill, $user))) {
                    $job->where('state', 'sending')->update(['state' => 'revoked', 'updated_at' => now()]);
                    return 'revoked';
                }
                $mail = (new Email())->from('billing@example.test')->to($user->email)
                    ->subject($user->locale === 'ar' ? 'نسخة الفاتورة' : 'Invoice copy')
                    ->text($user->locale === 'ar' ? 'الفاتورة مرفقة.' : 'Invoice attached.')
                    ->attach($pdf, 'invoice.pdf', 'application/pdf');
                $mail->getHeaders()->addIdHeader('Message-ID', $id.'@example.test');
                try {
                    $smtp = new EsmtpTransport('127.0.0.1', $port, false);
                    $smtp->getStream()->setTimeout(5);
                    $smtp->send($mail);
                    $state = 'sent';
                } catch (UnexpectedResponseException $e) {
                    $state = match (intdiv((int) $e->getCode(), 100)) {
                        4 => $row->attempts < 3 ? 'retry' : 'rejected',
                        5 => 'rejected',
                        default => 'review',
                    };
                } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface) {
                    $state = 'review';
                }
            }
        }
        $job->update(['state' => $state, 'available_at' => now()->addMinutes($row->attempts), 'updated_at' => now()]);
        return $state;
    }
}
