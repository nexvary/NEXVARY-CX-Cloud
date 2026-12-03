<?php

use App\Models\Tenant;
use App\Models\User;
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
        'path', 'domain', 'expire_on_close', 'lifetime'])->all();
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
abort_unless($operation === 'abilities' && $tenant, 422);
$user = User::where('email', $email)->where('tenant_id', $tenant->id)->sole();
echo json_encode($user->tokens()->where('name', 'like', 'device-%')->pluck('abilities')->values(), JSON_THROW_ON_ERROR);
