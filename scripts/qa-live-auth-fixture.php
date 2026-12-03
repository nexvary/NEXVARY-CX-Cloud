<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Install\Installation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (): never {
    fwrite(STDERR, "Synthetic authentication fixture failed.\n");
    exit(1);
});
abort_unless($app->environment('ci'), 403);
[$script, $operation, $slug] = $argv;
abort_unless(preg_match('/\Aci-auth-[a-f0-9]{14}\z/', $slug), 422);
$email = "$slug@example.test";

if ($operation === 'prepare' || $operation === 'restore') {
    $path = storage_path('installed');
    $marker = "Synthetic authentication fixture $slug\n";
    if ($operation === 'prepare' && !Installation::finished()) {
        $flag = fopen($path, 'x');
        try {
            abort_unless(fwrite($flag, $marker) === strlen($marker), 500);
        } finally {
            fclose($flag);
        }
    } elseif ($operation === 'restore' && !is_link($path) && is_file($path)
        && file_get_contents($path) === $marker) {
        unlink($path);
    }
    exit;
}

if ($operation === 'create') {
    $fixture = DB::transaction(static function () use ($slug, $email): array {
        $tenant = Tenant::create(['slug' => $slug, 'name' => 'Synthetic authentication lab', 'status' => 'active']);
        $password = bin2hex(random_bytes(24));
        $secret = (new Google2FA)->generateSecretKey(32);
        $recovery = strtoupper(implode('-', str_split(bin2hex(random_bytes(6)), 4)));
        $user = User::create(['tenant_id' => $tenant->id, 'email' => $email, 'name' => 'Synthetic administrator',
            'password' => Hash::make($password), 'mfa_enabled' => true, 'active' => true]);
        $user->forceFill(['email_verified_at' => now(), 'mfa_secret' => Crypt::encryptString($secret),
            'mfa_recovery_codes' => [Hash::make($recovery)]])->saveOrFail();
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        return compact('email', 'password', 'secret', 'recovery');
    });
    $fixture['cookie'] = collect(config('session'))->only(['cookie', 'secure', 'http_only', 'same_site',
        'path', 'domain', 'expire_on_close', 'lifetime', 'driver'])->all();
    echo json_encode($fixture, JSON_THROW_ON_ERROR);
    exit;
}

$tenant = Tenant::where('slug', $slug)->first();
if ($operation === 'delete') {
    if ($tenant) {
        DB::transaction(static function () use ($tenant, $email): void {
            $user = User::where('email', $email)->where('tenant_id', $tenant->id)->first();
            $user?->tokens()->delete();
            $user?->delete();
            $tenant->delete();
        });
    }
    exit;
}
abort_unless(in_array($operation, ['abilities', 'state'], true) && $tenant, 422);
$user = User::where('email', $email)->where('tenant_id', $tenant->id)->sole();
if ($operation === 'state') {
    echo json_encode([
        'active' => (bool) $user->active,
        'tenant_active' => $tenant->status === 'active',
        'email_verified' => $user->email_verified_at !== null,
        'mfa_enabled' => (bool) $user->mfa_enabled,
        'has_recovery_code' => count($user->mfa_recovery_codes ?? []) > 0,
        'generation' => (int) $user->mfa_generation,
        'issued_tokens' => $user->tokens()->count(),
    ], JSON_THROW_ON_ERROR);
    exit;
}
echo json_encode($user->tokens()->where('name', 'like', 'device-%')->pluck('abilities')->values(), JSON_THROW_ON_ERROR);
