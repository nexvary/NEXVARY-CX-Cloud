<?php

use App\Services\PBX\FreeSwitchService;

it('flushes only the requested account on each distinct active Sofia profile', function () {
    $service = Mockery::mock(FreeSwitchService::class)->makePartial();
    $service->shouldReceive('api')->once()->with('sofia xmlstatus')->ordered()->andReturn(<<<XML
<profiles>
  <alias><name>example.test</name></alias>
  <profile><name>internal</name></profile>
  <profile><name>internal</name></profile>
  <profile><name>other-profile</name></profile>
</profiles>
XML);
    $service->shouldReceive('api')->once()->with('sofia profile internal flush_inbound_reg 1001@first.test')
        ->ordered()->andReturn("+OK flushing\n");
    $service->shouldReceive('api')->once()->with('sofia profile other-profile flush_inbound_reg 1001@first.test')
        ->ordered()->andReturn("+OK flushing\n");

    expect($service->revokeRegistrations('1001', 'first.test'))->toBeTrue();
    Mockery::close();
});

it('requires a positive Sofia reply before acknowledging revocation', function () {
    $service = Mockery::mock(FreeSwitchService::class)->makePartial();
    $service->shouldReceive('api')->once()->with('sofia xmlstatus')
        ->andReturn('<profiles><profile><name>internal</name></profile></profiles>');
    $service->shouldReceive('api')->once()->with('sofia profile internal flush_inbound_reg 1001@first.test')
        ->andReturn('-ERR profile unavailable');

    expect($service->revokeRegistrations('1001', 'first.test'))->toBeFalse();
    Mockery::close();
});

it('distinguishes a missing directory account from an ambiguous ESL response', function () {
    $service = Mockery::mock(FreeSwitchService::class)->makePartial();
    $service->shouldReceive('api')->with('user_exists id 1001 first.test')->times(3)
        ->andReturn("true\n", 'false', '-ERR unavailable');

    expect($service->extensionDirectoryContains('1001', 'first.test'))->toBeTrue();
    expect($service->extensionDirectoryContains('1001', 'first.test'))->toBeFalse();
    expect($service->extensionDirectoryContains('1001', 'first.test'))->toBeNull();
    Mockery::close();
});
