<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class MfaController extends Controller
{
    public function show(): \Inertia\Response
    {
        abort_unless(session('mfa_pending'), 404);

        return Inertia::render('Auth/Mfa');
    }

    public function verify(Request $request): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->session()->get('mfa_pending'), 404);
        $request->validate(['code' => ['required', 'string', 'max:30']]);

        $user  = Auth::user();
        $input = trim($request->input('code'));
        $valid = false;
        $recovered = false;

        if (filled($user->mfa_secret)) {
            $secret = Crypt::decryptString($user->mfa_secret);

            // Try TOTP (6-digit code)
            if (preg_match('/^\d{6}$/', $input)) {
                $valid = (new \PragmaRX\Google2FA\Google2FA)->verifyKey($secret, $input);
            }

            if (! $valid && !empty($user->mfa_recovery_codes)) {
                $recovered = $this->consumeRecoveryCode($user, strtoupper($input));
                $valid = $recovered;
            }
        }

        if (! $valid) {
            return back()->withErrors(['code' => __('auth.mfa_invalid')]);
        }

        $request->session()->forget(['mfa_pending', 'mfa_recovery_grant', 'mfa_pending_secret']);
        if ($recovered) {
            $request->session()->put('mfa_recovery_grant', [
                'user_id' => $user->getKey(),
                'secret_version' => hash('sha256', $user->mfa_secret),
                'expires_at' => now()->addMinutes(10)->timestamp,
            ]);
        }
        $request->session()->regenerate(true);

        return redirect()->intended(route('dashboard'));
    }

    private function consumeRecoveryCode(User $user, string $input): bool
    {
        return DB::transaction(function () use ($user, $input) {
            $current = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if (!$current->mfa_enabled || blank($current->mfa_secret)) {
                return false;
            }

            $remaining = $current->mfa_recovery_codes ?? [];
            foreach ($remaining as $index => $hash) {
                if (Hash::check($input, $hash)) {
                    unset($remaining[$index]);
                    $current->update(['mfa_recovery_codes' => array_values($remaining)]);

                    return true;
                }
            }

            return false;
        });
    }
}
