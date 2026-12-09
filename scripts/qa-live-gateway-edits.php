<?php
use App\Http\Controllers\PBX\TrunkController;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\TrunkLifecycleService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$operation = $argv[1] ?? null;
if (!$app->environment('testing', 'ci') || !in_array($operation, ['udp', 'tcp', 'tls', 'delete'], true)) {
    throw new RuntimeException('Isolated call fixture required.');
}
$tenant = Tenant::where('slug', 'ci-tenant-a')->firstOrFail();
$actor = new User(['tenant_id' => $tenant->id]);
auth()->setUser($actor);
$trunk = Trunk::forTenant($tenant->id)->firstOrNew(['name' => 'Synthetic gateway edit proof']);
$service = $app->make(TrunkLifecycleService::class);
if ($operation === 'delete') {
    if ($trunk->exists) {
        $service->update($trunk, ['enabled' => false], allowOfflineDisable: true);
        $trunk->delete();
    }
    exit;
}
if (!$trunk->exists) {
    $trunk->fill([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic gateway edit proof', 'auth_mode' => 'ip_acl',
        'sip_host' => '127.0.0.1', 'sip_port' => 5291, 'realm' => 'gateway.test',
        'username' => 'synthetic', 'transport' => 'udp', 'register' => false,
        'enabled' => false, 'caller_id_in_from' => false,
    ]);
    $trunk->save();
}
if ($operation === 'udp') {
    $service->update($trunk, ['enabled' => true], bin2hex(random_bytes(12)));
} else {
    $before = $trunk->fresh()->getRawOriginal('sip_secret');
    $port = $operation === 'tls' ? 5293 : 5292;
    $request = Request::create('/pbx/trunks/'.$trunk->id, 'PATCH', [
        'name' => $trunk->name, 'auth_mode' => 'ip_acl', 'sip_host' => '127.0.0.1',
        'sip_port' => 5291, 'proxy' => '127.0.0.1:'.$port, 'transport' => $operation, 'caller_id_in_from' => true,
    ]);
    $request->setUserResolver(fn () => $actor);
    $app->make(TrunkController::class)->update($request, $trunk);
    if (!$before || $trunk->fresh()->getRawOriginal('sip_secret') !== $before) {
        throw new RuntimeException('A non-secret edit changed the stored credential.');
    }
}
echo $trunk->id, PHP_EOL;
