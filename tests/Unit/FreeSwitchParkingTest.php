<?php

use App\Services\PBX\FreeSwitchService;
use Illuminate\Support\Str;

it('reads only valid slots and channel IDs from the selected valet lot', function () {
    $fs = Mockery::mock(FreeSwitchService::class)->makePartial();
    $tenantId = (string) Str::uuid();
    $uuid = (string) Str::uuid();
    $fs->shouldReceive('api')->with("valet_info nexvary-{$tenantId}")->once()->andReturn(<<<XML
        <lots>
          <lot name="nexvary-{$tenantId}">
            <extension uuid="{$uuid}">700</extension>
            <extension uuid="invalid">701</extension>
            <extension uuid="{$uuid}">999</extension>
          </lot>
          <lot name="different"><extension uuid="{$uuid}">702</extension></lot>
        </lots>
        XML);

    expect($fs->listParkedCalls($tenantId))->toBe([['slot' => '700', 'uuid' => $uuid]]);
});

it('does not transfer a live leg when valet status is unavailable', function () {
    $fs = Mockery::mock(FreeSwitchService::class)->makePartial();
    $tenantId = (string) Str::uuid();
    $uuid = (string) Str::uuid();
    $fs->shouldReceive('api')->with("valet_info nexvary-{$tenantId}")->once()->andReturn('-ERR invalid command');
    $fs->shouldReceive('api')->with(Mockery::pattern('/^uuid_transfer /'))->never();

    expect($fs->parkCall($uuid, $tenantId))->toBe('');
});

it('rejects an acknowledgement for a different retriever UUID', function () {
    $fs = Mockery::mock(FreeSwitchService::class)->makePartial();
    $tenantId = (string) Str::uuid();
    $parked = (string) Str::uuid();
    $retriever = (string) Str::uuid();
    $fs->shouldReceive('api')->with("uuid_bridge {$parked} {$retriever}")->once()->andReturn("+OK {$parked}");

    expect($fs->pickupParked($retriever, $parked, $tenantId))->toBeFalse();
});
