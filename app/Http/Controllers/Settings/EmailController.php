<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Mail\ManagedSmtp;
use App\Services\Mail\SmtpFailure;
use App\Services\Mail\PbxHealthNotifications;
use App\Services\PBX\FraudAlertDelivery;
use App\Services\Mail\OwnerMailbox;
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
        $hasSecret = filled($settings['smtp_password'] ?? null);
        unset($settings['smtp_password']);
        $preferences = $owner && OwnerMailbox::recipient($request->user()) ? PbxHealthNotifications::preference() : null;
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
            'hasSecret' => $hasSecret,
            'pendingAddress' => $owner ? $request->session()->get('mailbox-confirmation.'.$request->user()->id.'.address') : null,
            'nativeOwner' => $owner && $request->user()->nativeOwnerLogin() !== null,
            'recipient' => $owner ? OwnerMailbox::recipient($request->user()) : null,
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
            'username' => ['nullable', 'required_with:smtp_password', 'string', 'max:254'],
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
            && (int) $previous['port'] === (int) $data['port'] && $previous['encryption'] === $data['encryption']
            && $previous['username'] === $data['username']) {
            $data['smtp_password'] = $previous['smtp_password'];
        }

        if (filled($data['username']) && blank($data['smtp_password'])) {
            throw ValidationException::withMessages(['smtp_password' => $request->user()->locale === 'ar'
                ? 'أعد إدخال كلمة مرور SMTP لهذا الحساب والخادم والمنفذ.'
                : 'Re-enter the SMTP password for this account and endpoint.']);
        }
        DB::transaction(function () use ($request, $data) {
            ManagedSmtp::store($data);
            $this->audit($request, 'email.configured');
        });

        return redirect()->route('email')->with('success', $request->user()->locale === 'ar'
            ? 'حُفظت الإعدادات. اختبر الاتصال ثم أرسل رسالة اختبار.'
            : 'Settings saved. Check the connection and send a test message.');
    }

    public function notifications(Request $request): RedirectResponse
    {
        abort_unless(OwnerMailbox::recipient($request->user()) !== null, 403);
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
            } catch (TransportExceptionInterface $error) {
                $failure = SmtpFailure::describe($error, $arabic);
                $connected = false;
            }
            $this->audit($request, $connected ? 'email.connection.accepted' : 'email.connection.failed');

            return redirect()->route('email')->with($connected ? 'success' : 'error', $connected
                ? ($arabic ? 'نجح الاتصال بخادم SMTP.' : 'SMTP connection succeeded.')
                : $failure);
        }
        $recipient = OwnerMailbox::recipient($request->user());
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
        } catch (TransportExceptionInterface $error) {
            $failure = SmtpFailure::describe($error, $arabic);
            $sent = false;
        }

        $this->audit($request, $sent ? 'email.test.accepted' : 'email.test.failed');

        return redirect()->route('email')->with($sent ? 'success' : 'error', $sent
            ? ($arabic ? 'قبل خادم SMTP رسالة الاختبار.' : 'SMTP accepted the test message.')
            : ($failure ?? ($arabic ? 'لم يقبل خادم SMTP رسالة الاختبار.' : 'SMTP did not accept the test message.')));
    }

    public function mailbox(Request $request): RedirectResponse
    {
        $owner = $request->user();
        abort_unless($owner->nativeOwnerLogin() !== null, 403);
        abort_unless($this->configured(), 409);
        $arabic = $owner->locale === 'ar';
        $key = 'mailbox-confirmation.'.$owner->id;
        if ($request->filled('pin')) {
            $data = $request->validate(['pin' => ['required', 'digits:8']]);
            $pending = $request->session()->get($key);
            if (!$pending || $pending['expires'] <= time()
                || !hash_equals($pending['digest'], hash_hmac('sha256', $data['pin'], config('app.key')))) {
                throw ValidationException::withMessages(['pin' => $arabic ? 'الرمز غير صالح أو انتهت صلاحيته.' : 'Invalid or expired code.']);
            }
            $request->session()->forget($key);
            DB::transaction(function () use ($request, $owner, $pending) {
                OwnerMailbox::confirm($owner, $pending['address']);
                $this->audit($request, 'email.recipient.confirmed');
            });

            return to_route('email')->with('success', $arabic ? 'تم تأكيد بريد الإشعارات.' : 'Notification address verified.');
        }

        $data = $request->validate(['address' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'current_password'], 'code' => ['required', 'digits:6']]);
        $this->verifyAuthenticator($request, $data['code']);
        $request->session()->forget($key);
        $pin = (string) random_int(10000000, 99999999);
        try {
            $sent = Mail::raw($arabic ? "رمز تأكيد بريد الإشعارات صالح لعشر دقائق $pin" : "Your verification code is $pin. It expires in ten minutes.",
                fn (Message $message) => $message->to($data['address'])->subject('NEXVARY CX Cloud')) !== null;
        } catch (TransportExceptionInterface $error) {
            $failure = SmtpFailure::describe($error, $arabic);
            $sent = false;
        }
        $this->audit($request, $sent ? 'email.recipient.requested' : 'email.recipient.failed');
        if (!$sent) {
            return to_route('email')->with('error', $failure ?? ($arabic ? 'تعذر إرسال رمز التأكيد.' : 'Unable to send verification code.'));
        }
        $request->session()->put($key, ['address' => $data['address'], 'expires' => time() + 600,
            'digest' => hash_hmac('sha256', $pin, config('app.key'))]);

        return to_route('email')->with('success', $arabic ? 'أدخل الرمز من بريدك خلال عشر دقائق.' : 'Enter the code from your inbox within ten minutes.');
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
            && (blank(config('mail.mailers.smtp.username')) || filled(config('mail.mailers.smtp.password')))
            && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) !== false;
    }
}
