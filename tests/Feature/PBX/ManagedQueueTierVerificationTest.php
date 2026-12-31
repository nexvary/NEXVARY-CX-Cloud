<?php

use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Tenant;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\ManagedQueueProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('confirms actual FreeSWITCH tier ordering before accepting managed agent allocation', function (array $reportedTier, bool $accepted) {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $tenant = Tenant::factory()->create();
    $queue = CallQueue::create(['tenant_id' => $tenant->id, 'name' => 'Synthetic managed queue', 'extension' => '3291', 'strategy' => CallQueue::MANAGED_STRATEGY]);
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true, 'number' => '2901']);
    $agent = CallAgent::factory()->create(['tenant_id' => $tenant->id, 'extension_id' => $extension->id, 'enabled' => true, 'status' => 'unavailable']);
    $queue->agents()->attach($agent->id, ['tenant_id' => $tenant->id, 'status' => 'available', 'priority' => 3]);
    $domain = $tenant->sipDomain();
    $queueName = "nexvary-q-{$queue->id}@{$domain}";
    $agentName = "nx-q-{$queue->id}-{$agent->id}";
    [$level, $position] = $reportedTier;

    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('reloadxml')->once()->andReturn('+OK');
    $switch->shouldReceive('api')->with("callcenter_config queue list tiers {$queueName}")->twice()
        ->andReturn("+OK\n", "queue|agent|state|level|position\n{$queueName}|{$agentName}|Ready|{$level}|{$position}\n+OK\n");
    $switch->shouldReceive('api')->with("callcenter_config queue reload {$queueName}")->once()->andReturn('+OK');
    $switch->shouldReceive('api')->with("callcenter_config agent get status {$agentName}")->byDefault()
        ->andReturn('Logged Out');

    $writer = Mockery::mock(FusionPbxConfigService::class);
    $writer->shouldReceive('assertTenantManifestsManaged')->with($domain)->once();
    $writer->shouldReceive('reconcileManagedQueue')->once()->andReturnUsing(function ($scope, $id, $dialplan, $definitions, $verify) use ($accepted) {
        $directory = sys_get_temp_dir().'/nx-queue-verification-'.Str::uuid();
        File::makeDirectory($directory, 0700);
        try {
            foreach ($definitions as $section => $content) {
                $paths[$section] = "{$directory}/{$section}.xml";
                File::put($paths[$section], $content);
            }
            expect($verify($paths))->toBe($accepted);
        } finally {
            File::deleteDirectory($directory);
        }
    });

    (new ManagedQueueProvisioningService($writer, $switch))->reconcile($queue, $domain, '<include/>', true);
})->with([
    'observed priority and level' => [[1, 3], true],
    'stale observed priority' => [[1, 1], false],
    'stale observed level' => [[2, 3], false],
    'invalid tier metadata' => [['bad', 3], false],
]);

it('never unloads a live or unverifiable queue during disable', function (string $reply) {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $queue = new CallQueue;
    $queue->id = (string) Str::uuid();
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->once()
        ->with("callcenter_config queue list members nexvary-q-{$queue->id}@lab.test")->andReturn($reply);
    $writer = Mockery::mock(FusionPbxConfigService::class);
    $writer->shouldNotReceive('reconcileManagedQueue');
    expect(fn () => (new ManagedQueueProvisioningService($writer, $switch))
        ->reconcile($queue, 'lab.test', null, false))->toThrow(RuntimeException::class, 'Cannot unload');
})->with(["uuid|state\nx|Trying\n+OK", "uuid|state\nx|Answered\n+OK", "uuid|state\nx|Waiting\n+OK", "-ERR"]);

it('preserves tiers if a new offer starts between preflight and the locked switch update', function () {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $queue = new CallQueue;
    $queue->id = (string) Str::uuid();
    $name = "nexvary-q-{$queue->id}@lab.test";
    $agent = "nx-q-{$queue->id}-".Str::uuid();
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with("callcenter_config queue list members {$name}")->twice()
        ->andReturn("+OK", "uuid|state\n".Str::uuid()."|Trying\n+OK");
    $switch->shouldReceive('api')->with('reloadxml')->once()->andReturn('+OK');
    $switch->shouldReceive('api')->with("callcenter_config queue list tiers {$name}")->once()
        ->andReturn("queue|agent|state|level|position\n{$name}|{$agent}|Ready|1|1\n+OK");
    $writer = Mockery::mock(FusionPbxConfigService::class);
    $writer->shouldReceive('reconcileManagedQueue')->once()->andReturnUsing(function ($domain, $id, $route, $definitions, $reload) {
        expect($reload(['queues' => '/nonexistent/queues.xml']))->toBeFalse();
    });
    (new ManagedQueueProvisioningService($writer, $switch))->reconcile($queue, 'lab.test', null, false);
});
