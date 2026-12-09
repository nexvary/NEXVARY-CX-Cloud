<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\BusinessHours;
use App\Models\DayNightMode;
use App\Models\Extension;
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

it('publishes a tenant-local schedule as an inbound target with calendar precedence and exclusive closing time', function () {
    $this->user->assignRole(Role::findOrCreate('admin', 'web'));
    config(['nexvary.installed' => true]);
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('supportsTimezone')->once()->with('America/New_York')->andReturn(true);
    $this->app->instance(BusinessHoursService::class, new BusinessHoursService($this->config, $switch));
    $captured = null;
    $this->config->shouldReceive('reconcileBusinessHoursDialplan')->once()->andReturnUsing(
        function ($domain, $id, $xml) use (&$captured) { $captured = simplexml_load_string($xml); },
    );
    $this->config->shouldReceive('reconcileInboundRoute')->once()->withArgs(
        fn ($route, $enabled) => $enabled && $route['domain'] === $this->tenant->sipDomain()
    );
    $this->app->instance(FusionPbxConfigService::class, $this->config);
    $other = Tenant::factory()->create();
    $foreign = BusinessHours::create(['tenant_id' => $other->id, 'name' => 'Foreign schedule', 'schedule' => [], 'timezone' => 'UTC']);
    $open = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '5701', 'enabled' => true]);
    $closed = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '5702', 'enabled' => true]);
    Extension::factory()->create(['tenant_id' => $other->id, 'number' => '5703', 'enabled' => true]);
    $this->actingAs($this->user);
    $settings = ['name' => 'Front desk', 'timezone' => 'America/New_York', 'enabled' => true,
        'holidays' => ['2027-12-24'], 'open_destination' => $open->number, 'closed_destination' => $closed->number,
        'schedule' => [
            ['day' => '2-6', 'open_time' => '09:00', 'close_time' => '12:00'],
            ['day' => '2-6', 'open_time' => '13:00', 'close_time' => '17:00'],
        ],
    ];
    $this->postJson(route('pbx.business-hours.store'), array_replace($settings, ['open_destination' => '5703']))
        ->assertUnprocessable()->assertJsonValidationErrors('open_destination');
    $this->post(route('pbx.business-hours.store'), $settings)->assertRedirect();
    $menu = BusinessHours::forTenant($this->tenant->id)->sole();
    expect((string) $captured->xpath("//action[@data='timezone=America/New_York']")[0]['inline'])->toBe('true')
        ->and((string) $captured->xpath('//extension[2]/condition[@year]')[0]['mday'])->toBe('24')
        ->and((string) $captured->xpath('//extension[3]/condition[@wday]')[0]['time-of-day'])->toBe('09:00:00-11:59:59')
        ->and((string) $captured->xpath('//extension[4]/condition[@wday]')[0]['time-of-day'])->toBe('13:00:00-16:59:59')
        ->and((string) $captured->xpath('//extension[5]//action[@application="bridge"]')[0]['data'])->toBe('user/5702@'.$this->tenant->sipDomain());

    $settings = ['name' => 'Main number', 'did' => '15555550199', 'enabled' => true, 'destination_type' => 'business_hours'];
    $this->postJson(route('pbx.inbound_routes.store'), $settings + ['destination' => $foreign->id])
        ->assertUnprocessable()->assertJsonValidationErrors('destination');
    $this->post(route('pbx.inbound_routes.store'), $settings + ['destination' => $menu->id])->assertRedirect();
    $this->patchJson(route('pbx.business-hours.update', $menu), ['enabled' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('enabled');
    $this->deleteJson(route('pbx.business-hours.destroy', $menu))->assertUnprocessable()->assertJsonValidationErrors('enabled');
});

it('keeps the prior day/night mode and route on a declined switch update', function () {
    $directory = sys_get_temp_dir().'/nexvary-day-night-'.Str::uuid();
    config(['nexvary.installed' => true, 'nexvary.freeswitch.conf_dir' => $directory]);
    $this->user->assignRole(Role::findOrCreate('admin', 'web'));
    $this->actingAs($this->user);
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('reloadDialplan')->times(5)->andReturn(true, true, false, true, true);
    $this->app->instance(FreeSwitchService::class, $switch);
    $day = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '5801', 'enabled' => true]);
    $night = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '5802', 'enabled' => true]);
    $foreign = Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'number' => '5803', 'enabled' => true]);
    $settings = ['name' => 'Manual route', 'mode' => 'day', 'day_destination' => $day->number,
        'night_destination' => $night->number, 'enabled' => true];

    try {
        $this->postJson(route('pbx.business-hours.store-day-night'), array_replace($settings, ['night_destination' => $foreign->number]))
            ->assertUnprocessable()->assertJsonValidationErrors('night_destination');
        $this->post(route('pbx.business-hours.store-day-night'), $settings)->assertRedirect();
        $profile = DayNightMode::forTenant($this->tenant->id)->sole();
        $path = "$directory/dialplan/{$this->tenant->sipDomain()}/nexvary-day-night-{$profile->id}.xml";
        $before = File::get($path);
        expect($before)->toContain('nexvary_day_night_mode=day', 'user/5801@'.$this->tenant->sipDomain());
        $this->post(route('pbx.inbound_routes.store'), ['name' => 'Manual route inbound', 'did' => '15555550198',
            'destination_type' => 'day_night', 'destination' => $profile->id, 'enabled' => true])->assertRedirect();

        $toggle = route('pbx.business-hours.toggle-day-night', $profile);
        $this->postJson($toggle)->assertServiceUnavailable();
        expect($profile->fresh()->mode)->toBe('day')->and(File::get($path))->toBe($before);
        $this->post($toggle)->assertRedirect();
        expect($profile->fresh()->mode)->toBe('night')->and(File::get($path))->toContain('user/5802@'.$this->tenant->sipDomain());

        $day->update(['enabled' => false]);
        $this->postJson($toggle)->assertUnprocessable()->assertJsonValidationErrors('day_destination');
        $this->deleteJson(route('pbx.business-hours.destroy-day-night', $profile))
            ->assertUnprocessable()->assertJsonValidationErrors('enabled');
        expect($profile->fresh()->mode)->toBe('night');
    } finally {
        File::deleteDirectory($directory);
    }
});

it('requires the selected organization for web schedule actions and returns JSON for a successful deletion', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $other = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => null])->assignRole(Role::findOrCreate('superadmin', 'web'));
    $own = BusinessHours::create(['tenant_id' => $this->tenant->id, 'name' => 'Selected schedule', 'schedule' => [], 'timezone' => 'UTC']);
    $foreign = BusinessHours::create(['tenant_id' => $other->id, 'name' => 'Foreign schedule', 'schedule' => [], 'timezone' => 'UTC']);
    $this->mock(BusinessHoursService::class)->shouldReceive('delete')->once()->withArgs(fn ($schedule) => $schedule->is($own));

    $this->actingAs($owner)->getJson(route('pbx.business-hours.index'))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $this->tenant->id]);
    $this->deleteJson(route('pbx.business-hours.destroy', $foreign))->assertNotFound();
    $this->deleteJson(route('pbx.business-hours.destroy', $own))->assertNoContent();
});
