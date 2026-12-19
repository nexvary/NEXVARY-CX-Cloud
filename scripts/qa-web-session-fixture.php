<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || config('database.connections.pgsql.database') !== 'cx_visual') {
    throw new RuntimeException('Isolated browser database required.');
}
[, $action, $email] = $argv;
if (!preg_match('/^qa-web-session-[a-z0-9-]+@example\.test$/D', $email)) {
    throw new RuntimeException('Synthetic identity required.');
}
$find = fn () => App\Models\User::where('email', $email)->firstOrFail();
if ($action === 'create') {
    $tenant = App\Models\Tenant::factory()->create();
    $user = App\Models\User::factory()->create([
        'email' => $email, 'tenant_id' => $tenant->id,
        'password' => 'Synthetic-session-initial-50',
    ]);
    $user->assignRole(Spatie\Permission\Models\Role::findOrCreate('admin'));
    if (str_contains($email, '-mfa-')) {
        $user->update([
            'mfa_enabled' => true,
            'mfa_secret' => Illuminate\Support\Facades\Crypt::encryptString((new PragmaRX\Google2FA\Google2FA())->generateSecretKey()),
            'mfa_recovery_codes' => [Illuminate\Support\Facades\Hash::make('1ABC-2345-6789')],
        ]);
    }
    exit;
}
$user = $find();
match ($action) {
    'downgrade' => $user->removeRole('admin'),
    'suspend' => $user->update(['active' => false]),
    'reset' => print(Illuminate\Support\Facades\Password::createToken($user)),
    'cleanup' => $user->delete(),
    default => throw new InvalidArgumentException('Unexpected fixture action.'),
};
