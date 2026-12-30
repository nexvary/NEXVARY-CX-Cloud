<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\ExtensionService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $failure) use (&$stage): never {
    fprintf(STDERR, "Consultation fixture failed at %s (%s %s:%d).\n", $stage, $failure::class, basename($failure->getFile()), $failure->getLine());
    exit(1);
});
if (!$app->environment('ci', 'testing')) {
    throw new RuntimeException('This fixture requires the isolated CI application.');
}

$stage = 'tenant';
[, $operation, $site] = $argv;
if (!in_array($site, ['a', 'b', 'agent'], true)) {
    throw new InvalidArgumentException('Unknown synthetic tenant.');
}
$tenant = Tenant::where('slug', $site === 'b' ? 'ci-tenant-b' : 'ci-tenant-a')->sole();
$email = 'synthetic-consultation-'.$site.'@example.test';
$label = 'Synthetic operator consultation';
$actor = User::where('tenant_id', $tenant->id)->where('email', $email)->first();
$extensions = $app->make(ExtensionService::class);

if (in_array($operation, ['setup', 'cleanup'], true)) {
    $stage = $operation;
    $destination = $site === 'a'
        ? Extension::forTenant($tenant->id)->where('number', '5295')->where('description', $label)->first()
        : null;
    if ($operation === 'cleanup') {
        if ($destination && $actor) {
            auth()->setUser($actor);
            $extensions->delete($destination);
        }
        if ($actor) {
            $actor->tokens()->delete();
            $actor->delete();
        }
        exit;
    }
    if ($actor || $destination) {
        throw new RuntimeException('The previous synthetic fixture needs cleanup.');
    }
    $actor = User::create([
        'name' => $label, 'email' => $email, 'tenant_id' => $tenant->id,
        'password' => Hash::make(Str::random(40)), 'active' => true,
    ]);
    $actor->assignRole(Role::findOrCreate($site === 'agent' ? 'agent' : 'admin', 'web'));
    if ($site === 'a') {
        auth()->setUser($actor);
        $extensions->create(['number' => '5295', 'description' => $label, 'sip_password' => $argv[3]]);
    }
    exit;
}

$stage = 'request';
$uuid = $argv[3] ?? '';
if (!$actor || !Str::isUuid($uuid) || !in_array($operation, ['start', 'status', 'cancel', 'complete'], true)) {
    throw new InvalidArgumentException('Invalid synthetic consultation request.');
}
$path = match ($operation) {
    'start' => "/{$uuid}/consultations",
    'status' => "/consultations/{$uuid}",
    default => "/consultations/{$uuid}/{$operation}",
};
$ability = match ($argv[5] ?? 'manage') {
    'manage' => 'calls.manage',
    'read' => 'calls.read',
    'wildcard' => '*',
    default => throw new InvalidArgumentException('Unknown consultation test ability.'),
};
$token = $actor->createToken('synthetic-consultation', [$ability], now()->addMinute());
try {
    $form = $operation === 'start' ? ['extension_id' => Extension::forTenant($tenant->id)
        ->where('number', '5295')->where('description', $label)->sole()->id] : [];
    $request = Request::create('/api/v1/calls'.$path, $operation === 'status' ? 'GET' : 'POST', $form,
        server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken]);
    $response = $app->make(Kernel::class)->handle($request);
    $expected = (int) ($argv[4] ?? ($operation === 'start' ? 202 : 200));
    if ($response->getStatusCode() !== $expected) {
        fprintf(STDERR, "Synthetic consultation %s returned HTTP %d, expected %d.\n", $operation, $response->getStatusCode(), $expected);
        throw new RuntimeException('Unexpected consultation HTTP status.');
    }
    if ($expected < 400) {
        $result = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        if (!Str::isUuid($result['id'] ?? '') || ($result['destination'] ?? '') !== '5295'
            || !in_array($result['state'] ?? '', ['starting', 'ringing', 'consulting', 'restored', 'completed', 'ended'], true)) {
            throw new RuntimeException('Invalid synthetic consultation response.');
        }
        echo $operation === 'start' ? $result['id'] : $result['state'], PHP_EOL;
    }
} finally {
    $token->accessToken->delete();
}
