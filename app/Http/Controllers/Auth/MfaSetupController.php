<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use PragmaRX\Google2FA\Google2FA;

class MfaSetupController extends Controller
{
    private Google2FA $totp;

    public function __construct()
    {
        $this->totp = new Google2FA();
    }

    // ── Enroll ────────────────────────────────────────────────────────────────

    /**
     * Show QR code enrollment page.
     * Generates a fresh secret and stores it encrypted in the session
     * (not on the user model) until confirmed.
     */
    public function showEnroll(Request $request)
    {
        $user = $request->user();
        $canReplace = $this->canReplaceAuthenticator($request, $user);
        $replacing = $user->mfa_enabled && $request->boolean('replace');
        abort_if($replacing && !$canReplace, 403);

        $secret = null;
        $qr = null;
        if (!$user->mfa_enabled || $replacing) {
            $secret = $request->session()->get('mfa_pending_secret')
                ?? $this->totp->generateSecretKey(32);
            $request->session()->put('mfa_pending_secret', $secret);

            $otpAuthUri = $this->totp->getQRCodeUrl(
                company: config('app.name', 'NEXVARY CX'),
                holder: $user->email,
                secret: $secret,
            );
            $writer = new Writer(new ImageRenderer(new RendererStyle(200), new SvgImageBackEnd()));
            $qr = 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($otpAuthUri));
        }

        return Inertia::render('Settings/MfaSetup', [
            'qr_data_uri' => $qr,
            'secret' => $secret,
            'enrolled' => $user->mfa_enabled,
            'replacing' => $replacing,
            'can_replace' => $canReplace,
        ])->toResponse($request)->header('Cache-Control', 'no-store');
    }

    /**
     * Confirm the TOTP code and activate MFA.
     * Generates recovery codes and encrypts the secret on the user model.
     */
    public function enable(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        abort_if($user->mfa_enabled && !$this->canReplaceAuthenticator($request, $user), 403);

        $secret = $request->session()->get('mfa_pending_secret');

        if (! $secret || ! $this->totp->verifyKey($secret, $request->input('code'))) {
            return back()->withErrors(['code' => __('auth.mfa_invalid')]);
        }

        $recoveryCodes = $this->generateRecoveryCodes();

        $updates = [
            'mfa_enabled'        => true,
            'mfa_secret'         => Crypt::encryptString($secret),
            'mfa_recovery_codes' => array_map(fn ($c) => Hash::make($c), $recoveryCodes),
            'mfa_enrolled_at'    => now(),
        ];
        DB::transaction(function () use ($request, $updates) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->getKey());
            abort_if($user->mfa_enabled && !$this->canReplaceAuthenticator($request, $user), 403);
            $user->update($updates);
        });

        $request->session()->forget(['mfa_pending_secret', 'mfa_recovery_grant']);

        // Show recovery codes exactly once; store them in session for the response page
        $request->session()->put('mfa_new_recovery_codes', $recoveryCodes);

        return redirect()->route('settings.mfa.recovery');
    }

    // ── Recovery codes ────────────────────────────────────────────────────────

    public function showRecoveryCodes(Request $request)
    {
        $codes = $request->session()->pull('mfa_new_recovery_codes', []);

        return Inertia::render('Settings/MfaRecoveryCodes', [
            'codes'      => $codes,
            'just_set'   => count($codes) > 0,
        ])->toResponse($request)->header('Cache-Control', 'no-store');
    }

    public function regenerateCodes(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate(['password' => ['required']]);

        $user = $request->user();

        if (! Hash::check($request->input('password'), $user->password)) {
            return back()->withErrors(['password' => __('auth.password')]);
        }

        $recoveryCodes = $this->generateRecoveryCodes();

        $user->update([
            'mfa_recovery_codes' => array_map(fn ($c) => Hash::make($c), $recoveryCodes),
        ]);

        $request->session()->put('mfa_new_recovery_codes', $recoveryCodes);

        return redirect()->route('settings.mfa.recovery');
    }

    // ── Disable ───────────────────────────────────────────────────────────────

    /**
     * Disable MFA. Requires current password AND a valid TOTP code
     * to prevent session hijacking from disabling MFA silently.
     */
    public function disable(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'password' => ['required'],
            'code'     => ['required', 'digits:6'],
        ]);

        $user = $request->user();

        if (! Hash::check($request->input('password'), $user->password)) {
            return back()->withErrors(['password' => __('auth.password')]);
        }

        $secret = Crypt::decryptString($user->mfa_secret);

        if (! $this->totp->verifyKey($secret, $request->input('code'))) {
            return back()->withErrors(['code' => __('auth.mfa_invalid')]);
        }

        $user->update([
            'mfa_enabled'        => false,
            'mfa_secret'         => null,
            'mfa_recovery_codes' => null,
            'mfa_enrolled_at'    => null,
        ]);

        return redirect()->route('settings.mfa.enroll')
                         ->with('success', __('auth.mfa_disabled'));
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function canReplaceAuthenticator(Request $request, User $user): bool
    {
        $grant = $request->session()->get('mfa_recovery_grant');

        return $user->mfa_enabled && filled($user->mfa_secret)
            && ($grant['user_id'] ?? null) === $user->getKey()
            && ($grant['expires_at'] ?? 0) > now()->timestamp
            && hash_equals(hash('sha256', $user->mfa_secret), $grant['secret_version'] ?? '');
    }

    private function generateRecoveryCodes(int $count = 10): array
    {
        return array_map(
            fn () => strtoupper(
                implode('-', str_split(Str::random(12), 4))
            ),
            array_fill(0, $count, null)
        );
    }
}
