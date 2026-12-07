<?php

use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\PbxServiceMonitor;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

uses(Tests\TestCase::class);

beforeEach(function () {
    $this->temporaryStorage = sys_get_temp_dir().'/nx-health-'.Str::uuid();
    $this->app->useStoragePath($this->temporaryStorage);
    config(['cache.stores.file.path' => $this->temporaryStorage.'/cache', 'cache.stores.file.lock_path' => $this->temporaryStorage.'/cache']);
});

afterEach(function () {
    File::deleteDirectory($this->temporaryStorage);
});

it('deduplicates an outage, records its recovery and detects a stale sample', function () {
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('probe')->andReturn(false, false, true, false);
    $switch->shouldReceive('disconnect')->times(4);
    $monitor = Mockery::mock(PbxServiceMonitor::class, [$switch])->makePartial()->shouldAllowMockingProtectedMethods();
    $monitor->shouldReceive('databaseReachable')->andReturn(true);
    $monitor->shouldReceive('redisReachable')->andReturn(true);

    expect($monitor->latest()['stale'])->toBeTrue();
    $monitor->sample();
    $first = $monitor->latest()['services']['freeswitch'];
    expect($first['up'])->toBeFalse()->and($first['alert']['recovered_at'])->toBeNull();
    $this->travel(60)->seconds();
    $monitor->sample();
    expect($monitor->latest()['services']['freeswitch']['alert'])->toBe($first['alert']);

    $this->travel(60)->seconds();
    $monitor->sample();
    $recovered = $monitor->latest()['services']['freeswitch'];
    expect($recovered['up'])->toBeTrue()->and($recovered['alert']['id'])->toBe($first['alert']['id']);
    expect($recovered['alert']['recovered_at'])->not->toBeNull();

    $this->travel(180)->seconds();
    expect($monitor->latest()['stale'])->toBeTrue();
    $monitor->sample();
    expect($monitor->latest()['stale'])->toBeFalse();
    expect($monitor->latest()['services']['freeswitch']['alert']['id'])->not->toBe($first['alert']['id']);

    config(['nexvary.freeswitch.fusionpbx' => true]);
    expect($monitor->latest())->toMatchArray(['mode' => 'managed', 'stale' => true, 'checked_at' => null]);
});

it('observes worker processing, stores one outage and retains a recovered incident', function () {
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('probe')->andReturn(true);
    $switch->shouldReceive('disconnect')->times(5);
    $monitor = Mockery::mock(PbxServiceMonitor::class, [$switch])->makePartial()->shouldAllowMockingProtectedMethods();
    $monitor->shouldReceive('databaseReachable')->andReturn(true);
    $monitor->shouldReceive('redisReachable')->andReturn(true);
    $heartbeat = new \App\Jobs\RecordQueueHeartbeat;

    $monitor->sample();
    expect($monitor->latest()['services'])->not->toHaveKey('queue_worker');
    $heartbeat->handle();
    $monitor->sample();
    expect($monitor->latest()['services']['queue_worker']['up'])->toBeTrue();

    $this->travel(180)->seconds();
    $monitor->sample();
    $monitor->sample();
    $alert = $monitor->latest()['services']['queue_worker']['alert'];
    expect($monitor->latest()['history'])->toBe([['service' => 'queue_worker'] + $alert]);

    $heartbeat->handle();
    $monitor->sample();
    expect($monitor->latest()['services']['queue_worker']['up'])->toBeTrue();
    expect($monitor->latest()['history'][0]['id'])->toBe($alert['id']);
    expect($monitor->latest()['history'][0]['recovered_at'])->not->toBeNull();
});

it('records outage and recovery on the configured Nginx to Laravel path', function () {
    $url = 'http://test-nginx.example.test/api/health';
    config(['nexvary.web_health_url' => $url]);
    \Illuminate\Support\Facades\Http::preventStrayRequests()->fake([
        $url => \Illuminate\Support\Facades\Http::sequence()->push(['status' => 'ok'])->pushStatus(503)->push(['status' => 'ok']),
    ]);
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('probe')->andReturn(true);
    $switch->shouldReceive('disconnect')->times(3);
    $monitor = Mockery::mock(PbxServiceMonitor::class, [$switch])->makePartial()->shouldAllowMockingProtectedMethods();
    $monitor->shouldReceive('databaseReachable')->andReturn(true);
    $monitor->shouldReceive('redisReachable')->andReturn(true);

    $monitor->sample();
    expect($monitor->latest()['services']['web_application']['up'])->toBeTrue();
    $monitor->sample();
    $alert = $monitor->latest()['services']['web_application']['alert'];
    expect($monitor->latest()['services']['web_application']['up'])->toBeFalse();
    $monitor->sample();
    expect($monitor->latest()['services']['web_application']['up'])->toBeTrue()
        ->and($monitor->latest()['history'][0]['id'])->toBe($alert['id'])
        ->and($monitor->latest()['history'][0]['recovered_at'])->not->toBeNull();
});
