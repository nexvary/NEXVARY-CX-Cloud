<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Mail\ManagedSmtp;
use App\Services\Mail\PbxHealthNotifications;
use App\Services\PBX\FraudAlertDelivery;
use App\Services\PBX\PbxMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

class EmailController extends Controller
{
    public function index(Request $request): Response
    {
        $owner = $request->user()->isSystemOwner();

        $settings = $owner ? ManagedSmtp::read() : null;
        unset($settings['smtp_password']);
        $preferences = $owner && PbxMode::fusionPbx() ? PbxHealthNotifications::preference() : null;
        if ($preferences !== null) {
            $preferences = ['outages' => (bool) ($preferences['outages'] ?? false),
                'recoveries' => (bool) ($preferences['recoveries'] ?? false),
                'security' => FraudAlertDelivery::recipient() !== null];
        }

        return Inertia::render('Settings/Email', [
            'configured' => $this->configured(),
            'canTest' => $owner,
            'allowedHosts' => $owner ? ManagedSmtp::hosts() : [],
            'settings' => $settings,
            'pbxNotifications' => $preferences,
            'attempts' => $owner ? DB::table('audit_logs')->whereNull('tenant_id')
                ->whereIn('action', [
                    'email.test.accepted', 'email.test.failed', 'email.connection.accepted', 'email.connection.failed',
                    'email.account_recovery.transport_completed', 'email.account_recovery.failed',
                    'email.account_recovery.transport_unavailable', 'email.account_recovery.discarded',
                ])
                ->latest()->limit(10)->get(['id', 'action', 'created_at']) : [],
        ]);
    }

    public function configure(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSystemOwner() && ManagedSmtp::hosts() !== [], 403);
        $data = $request->validate([
            'host' => ['required', Rule::in(ManagedSmtp::hosts())],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', 'in:starttls,smtps'],
            'username' => ['nullable', 'string', 'max:254'],
            'smtp_password' => ['nullable', 'string', 'max:1024'],
            'from_address' => ['required', 'email', 'max:254'],
            'from_name' => ['required', 'string', 'max:120'],
            'reply_to' => ['nullable', 'email', 'max:254'],
            'password' => ['required', 'current_password'],
            'code' => ['required', 'digits:6'],
        ]);
        $this->verifyAuthenticator($request, $data['code']);
        unset($data['password'], $data['code']);
        $data += ['username' => null, 'smtp_password' => null, 'reply_to' => null];
        $previous = ManagedSmtp::read();
        if (blank($data['smtp_password']) && $previous && $previous['host'] === $data['host']
            && $previous['username'] === $data['username']) {
            $data['smtp_password'] = $previous['smtp_password'];
        }

        DB::transaction(function () use ($request, $data) {
            ManagedSmtp::store($data);
            $this->audit($request, 'email.configured');
        });

        return redirect()->route('email');
    }

    public function notifications(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSystemOwner() && PbxMode::fusionPbx(), 403);
        $data = $request->validate([
            'outages' => ['required', 'boolean'],
            'recoveries' => ['required', 'boolean'],
            'security' => ['sometimes', 'boolean'],
            'password' => ['required', 'current_password'],
            'code' => ['required', 'digits:6'],
        ]);
        $this->verifyAuthenticator($request, $data['code']);
        DB::transaction(function () use ($request, $data) {
            PbxHealthNotifications::configure($request->user(), (bool) $data['outages'], (bool) $data['recoveries'],
                isset($data['security']) ? (bool) $data['security'] : null);
            $this->audit($request, 'email.pbx_notifications.configured');
        });

        return redirect()->route('email');
    }

    public function test(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSystemOwner(), 403);
        $request->validate(['password' => ['required', 'current_password'], 'operation' => ['nullable', 'in:send,connection']]);
        abort_unless($this->configured(), 409, 'A NEXVARY SMTP transport is required.');

        $arabic = $request->user()->locale === 'ar';
        if ($request->input('operation') === 'connection') {
            $transport = Mail::getSymfonyTransport();
            abort_unless($transport instanceof EsmtpTransport, 409, 'An SMTP transport is required.');
            try {
                $transport->start();
                $transport->stop();
                $connected = true;
            } catch (TransportExceptionInterface) {
                $connected = false;
            }
            $this->audit($request, $connected ? 'email.connection.accepted' : 'email.connection.failed');

            return redirect()->route('email')->with($connected ? 'success' : 'error', $connected
                ? ($arabic ? 'نجح الاتصال بخادم SMTP.' : 'SMTP connection succeeded.')
                : ($arabic ? 'أخفق الاتصال بخادم SMTP.' : 'SMTP connection failed.'));
        }
        $recipient = $request->user()->email;
        if (blank($recipient)) {
            return redirect()->route('email')->with('error', $arabic
                ? 'يتطلب إرسال رسالة اختبار عنوان بريد إلكتروني لحسابك.'
                : 'Sending a test message requires an email address on your account.');
        }
        try {
            $sent = Mail::raw(
                $arabic ? 'هذه رسالة اختبار لإشعارات NEXVARY CX Cloud.' : 'This is a test of NEXVARY CX Cloud email notifications.',
                fn (Message $message) => $message->to($recipient)->subject(
                    $arabic ? 'اختبار بريد NEXVARY CX Cloud' : 'NEXVARY CX Cloud email test'
                ),
            ) !== null;
        } catch (TransportExceptionInterface) {
            $sent = false;
        }

        $this->audit($request, $sent ? 'email.test.accepted' : 'email.test.failed');

        return redirect()->route('email')->with($sent ? 'success' : 'error', $sent
            ? ($arabic ? 'قبل خادم SMTP رسالة الاختبار.' : 'SMTP accepted the test message.')
            : ($arabic ? 'لم يقبل خادم SMTP رسالة الاختبار.' : 'SMTP did not accept the test message.'));
    }

    private function verifyAuthenticator(Request $request, string $code): void
    {
        $user = $request->user();
        abort_unless($user->mfa_enabled && filled($user->mfa_secret), 403);
        if (!(new Google2FA)->verifyKey(Crypt::decryptString($user->mfa_secret), $code)) {
            throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
        }
    }

    private function audit(Request $request, string $action): void
    {
        DB::table('audit_logs')->insert([
            'id' => Str::uuid(), 'user_id' => $request->user()->id, 'action' => $action,
            'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function configured(): bool
    {
        return config('mail.default') === 'smtp'
            && filled(config('mail.mailers.smtp.host'))
            && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) !== false;
    }
}
