<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\BusinessHours;
use App\Models\DayNightMode;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\BusinessHoursService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->tenant  = Tenant::factory()->create();
    $this->user    = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->config = Mockery::mock(FusionPbxConfigService::class);
    $this->config->shouldReceive('reconcileBusinessHoursDialplan')->byDefault();
    $this->service = new BusinessHoursService($this->config, Mockery::mock(FreeSwitchService::class));
});

it('creates a business hours schedule and writes dialplan', function () {
    $this->config->shouldReceive('reconcileBusinessHoursDialplan')->once()
        ->withArgs(function ($domain, $id, $xml) {
            $document = new DOMDocument();
            $document->loadXML($xml);
            $xpath = new DOMXPath($document);

            return $domain === $this->tenant->sipDomain()
                && $xpath->evaluate('string(//condition/@wday)') === '2-6'
                && $xpath->evaluate('string(//condition/@time-of-day)') === '09:00:00-17:00:00'
                && $xpath->evaluate('string(//action/@application)') === 'set';
        });

    $bh = $this->service->create([
        'tenant_id' => $this->tenant->id,
        'name'      => 'Standard',
        'schedule'  => [
            ['day' => '2-6', 'open_time' => '09:00:00', 'close_time' => '17:00:00'],
        ],
        'timezone' => 'America/New_York',
        'enabled'  => true,
    ]);

    expect($bh->name)->toBe('Standard');
    expect(BusinessHours::withoutGlobalScopes()->count())->toBe(1);
});

it('toggles day/night mode', function () {
    $dnm = $this->service->createDayNight([
        'tenant_id'       => $this->tenant->id,
        'name'            => 'Main',
        'mode'            => 'day',
        'day_destination' => '1001',
        'enabled'         => true,
    ]);

    $dnm = $this->service->toggleMode($dnm);
    expect($dnm->mode)->toBe('night');

    $dnm = $this->service->toggleMode($dnm);
    expect($dnm->mode)->toBe('day');
});

it('removes dialplan when schedule disabled', function () {
    $this->config->shouldReceive('reconcileBusinessHoursDialplan')
        ->with($this->tenant->sipDomain(), Mockery::type('string'), null, Mockery::type(Closure::class))->once();

    $bh = $this->service->create([
        'tenant_id' => $this->tenant->id,
        'name'      => 'Test',
        'schedule'  => [],
        'timezone'  => 'UTC',
        'enabled'   => true,
    ]);

    $this->service->update($bh, ['enabled' => false]);
});

it('denies cross-tenant access to day/night toggle', function () {
    $other = Tenant::factory()->create();
    $dnm   = DayNightMode::factory()->create(['tenant_id' => $other->id, 'mode' => 'day']);

    $this->actingAs($this->user)
        ->post(route('pbx.business-hours.toggle-day-night', $dnm))
        ->assertStatus(404);
});

it('validates the nested schedule and temporal inputs before publishing or persisting', function () {
    config(['nexvary.installed' => true]);
    $this->app->instance(BusinessHoursService::class, $this->service);
    $this->user->assignRole(Role::findOrCreate('admin', 'web'));
    $this->config->shouldNotReceive('reconcileBusinessHoursDialplan');
    $valid = [
        'name' => 'Standard', 'timezone' => 'UTC',
        'schedule' => [['day' => '2', 'open_time' => '09:00', 'close_time' => '17:00']],
    ];
    $invalid = [
        ['timezone' => 'Not/AZone', 'holidays' => ['2026-02-30']],
        ['schedule' => [['day' => '6-2', 'open_time' => '09:00', 'close_time' => '09:00:00']]],
        ['schedule' => [['day' => '2', 'open_time' => '09:00', 'close_time' => '17:00', 'extra' => true]]],
    ];

    $this->actingAs($this->user);
    $this->postJson(route('pbx.business-hours.store'), array_replace($valid, $invalid[0]))
        ->assertUnprocessable()->assertJsonValidationErrors(['timezone', 'holidays.0']);
    $this->postJson(route('pbx.business-hours.store'), array_replace($valid, $invalid[1]))
        ->assertUnprocessable()->assertJsonValidationErrors(['schedule.0.day', 'schedule.0.close_time']);
    $this->postJson(route('pbx.business-hours.store'), array_replace($valid, $invalid[2]))
        ->assertUnprocessable()->assertJsonValidationErrors('schedule.0');
    $this->assertDatabaseCount('business_hours', 0);
});

it('loads the schedules page through the normal service binding', function () {
    config(['nexvary.installed' => true]);
    $this->user->assignRole(Role::findOrCreate('admin', 'web'));

    $this->actingAs($this->user)->get(route('pbx.business-hours.index'))
        ->assertInertia(fn ($page) => $page->component('PBX/BusinessHours/Index')->has('schedules', 0));
});

it('restores the prior XML and database schedule when FreeSWITCH rejects a new configuration', function () {
    $directory = sys_get_temp_dir().'/nexvary-business-hours-'.Str::uuid();
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('reloadDialplan')->times(3)->andReturn(true, false, true);
    $service = new BusinessHoursService(new FusionPbxConfigService($directory), $switch);
    $schedule = [['day' => '1', 'open_time' => '09:00', 'close_time' => '17:00']];
    try {
        $hours = $service->create([
            'tenant_id' => $this->tenant->id, 'name' => 'Existing schedule',
            'timezone' => 'UTC', 'schedule' => $schedule, 'enabled' => true,
        ]);
        $path = $directory.'/dialplan/'.$this->tenant->sipDomain()."/nexvary-bh-{$hours->id}.xml";
        $previous = File::get($path);

        expect(fn () => $service->update($hours, [
            'name' => 'Revised schedule',
            'schedule' => [['day' => '2-6', 'open_time' => '08:00', 'close_time' => '14:30']],
        ]))->toThrow(HttpException::class, 'FreeSWITCH did not accept the business hours dialplan configuration.');

        $this->assertDatabaseHas('business_hours', ['id' => $hours->id, 'name' => 'Existing schedule']);
        expect(BusinessHours::forTenant($this->tenant->id)->findOrFail($hours->id)->schedule)->toBe($schedule)
            ->and(File::get($path))->toBe($previous);
    } finally {
        File::deleteDirectory($directory);
    }
});
