<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('requires the explicit consultation ability on the operator API before accessing the switch', function (array $abilities) {
    $tenant = Tenant::factory()->create();
    $operator = User::factory()->create(['tenant_id' => $tenant->id]);
    $operator->assignRole(Role::findOrCreate('admin', 'web'));
    $destination = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true]);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('connect');

    $token = $operator->createToken('synthetic operator token', $abilities)->plainTextToken;
    $call = Str::uuid();
    $this->withToken($token)->postJson("/api/v1/calls/{$call}/consultations", ['extension_id' => $destination->id])
        ->assertForbidden();
    $this->postJson("/api/v1/calls/{$call}/consultations")->assertForbidden();
    $this->getJson("/api/v1/calls/consultations/{$call}")->assertForbidden();
    $this->postJson("/api/v1/calls/consultations/{$call}/cancel")->assertForbidden();
    $this->postJson("/api/v1/calls/consultations/{$call}/complete")->assertForbidden();
})->with([
    'call read' => [['calls.read']],
    'generic wildcard' => [['*']],
]);

it('scopes consultations, rejects completion when ringing and observes both cancel and transfer', function (string $surface) {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $actor = User::factory()->create(['tenant_id' => $tenant->id]);
    $outsider = User::factory()->create(['tenant_id' => $other->id]);
    $actor->assignRole(Role::findOrCreate('admin', 'web'));
    $outsider->assignRole(Role::findOrCreate('admin', 'web'));
    $destination = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '5701', 'enabled' => true]);
    $foreign = Extension::factory()->create(['tenant_id' => $other->id, 'number' => '5702', 'enabled' => true]);
    $caller = (string) Str::uuid();
    $operator = (string) Str::uuid();
    $target = null;
    $holding = false;
    $answered = false;
    $domain = $tenant->sipDomain();
    $peers = [$caller => $operator, $operator => $caller];

    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('connect')->andReturn(true);
    $switch->shouldReceive('disconnect');
    $switch->shouldReceive('queueConsultation')->twice()->andReturnUsing(
        function ($leg, $destinationLeg, $number, $requestedDomain) use ($operator, $domain, &$holding, &$target) {
            expect($leg)->toBe($operator)->and($number)->toBe('5701')->and($requestedDomain)->toBe($domain);
            $target = $destinationLeg;
            $holding = true;

            return true;
        },
    );
    $switch->shouldReceive('api')->andReturnUsing(function (string $command) use (
        $caller, $operator, $domain, &$target, &$peers, &$holding, &$answered,
    ) {
        [$action, $id, $attribute] = array_pad(explode(' ', $command, 3), 3, null);
        if ($action === 'uuid_exists') {
            return (isset($peers[$id]) || $target === $id) ? 'true' : 'false';
        }
        if ($action === 'uuid_kill') {
            expect($answered)->toBeTrue();
            if ($id === $target) {
                unset($peers[$target]);
                $target = null;
                $peers[$caller] = $operator;
                $peers[$operator] = $caller;
            } else {
                expect($id)->toBe($operator);
                unset($peers[$operator]);
                $peers[$caller] = $target;
                $peers[$target] = $caller;
            }
            $holding = false;

            return '+OK';
        }
        expect($action)->toBe('uuid_getvar');

        return match ($attribute) {
            'domain_name' => $domain,
            'signal_bond' => $peers[$id] ?? '_undef_',
            'soft_holding_uuid' => $holding && $id === $operator ? $caller : '_undef_',
            'endpoint_disposition' => $id === $target && !$answered ? 'EARLY MEDIA' : 'ANSWER',
            'sip_auth_username', 'dialed_user' => '_undef_',
        };
    });
    $this->app->instance(FreeSwitchService::class, $switch);

    [$start, $prefix] = match ($surface) {
        'web' => ["/call-center/live/{$operator}/consultations", '/call-center/live/consultations/'],
        'api' => ["/api/v1/calls/{$operator}/consultations", '/api/v1/calls/consultations/'],
        'mobile' => ["/api/mobile/v1/operator/calls/{$operator}/consultations", '/api/mobile/v1/operator/consultations/'],
    };
    $tokens = [];
    $use = function (User $user) use ($surface, &$tokens): void {
        if ($surface === 'web') {
            $this->actingAs($user);
            return;
        }
        if ($surface === 'mobile' && !$user->mfa_enabled) {
            $user->update([
                'mfa_enabled' => true,
                'mfa_secret' => \Illuminate\Support\Facades\Crypt::encryptString((new \PragmaRX\Google2FA\Google2FA)->generateSecretKey()),
            ]);
        }
        $tokens[$user->id] ??= $user->createToken('consultation fixture', $surface === 'mobile'
            ? ['mobile', 'mobile.calls.manage'] : ['calls.manage'])->plainTextToken;
        auth()->forgetGuards();
        $this->withToken($tokens[$user->id]);
    };
    $use($actor);
    $this->postJson($start, ['extension_id' => $foreign->id])->assertNotFound();
    $pending = $this->postJson($start, ['extension_id' => $destination->id])->assertAccepted()->assertJsonPath('state', 'starting')->json('id');
    $path = $prefix.$pending;
    $use($outsider);
    $this->getJson($path)->assertNotFound();
    $use($actor);
    $this->getJson($path)->assertOk()->assertJsonPath('state', 'ringing');
    $this->postJson($path.'/complete')->assertConflict();
    $this->postJson($start, ['extension_id' => $destination->id])->assertConflict();
    $answered = true;
    $peers[$operator] = $target;
    $peers[$target] = $operator;
    $this->getJson($path)->assertOk()->assertJsonPath('state', 'consulting');
    $this->postJson($path.'/cancel')->assertOk()->assertJsonPath('state', 'restored');
    $this->postJson($path.'/cancel')->assertOk()->assertJsonPath('state', 'restored');

    $pending = $this->postJson($start, ['extension_id' => $destination->id])->assertAccepted()->json('id');
    $path = $prefix.$pending;
    $peers[$operator] = $target;
    $peers[$target] = $operator;
    $this->postJson($path.'/complete')->assertOk()->assertJsonPath('state', 'completed');
    expect($peers[$caller])->toBe($target)->and(Cache::has('pbx:consultation-start:'.$caller))->toBeFalse();
})->with(['web', 'api', 'mobile']);

it('preserves an existing consultation across denied mutations by a different administrator', function (string $surface, bool $sameTenant) {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => $tenant->id]);
    $other = User::factory()->create([
        'tenant_id' => $sameTenant ? $tenant->id : Tenant::factory()->create()->id,
        'mfa_enabled' => true,
        'mfa_secret' => \Illuminate\Support\Facades\Crypt::encryptString((new \PragmaRX\Google2FA\Google2FA)->generateSecretKey()),
    ]);
    $other->assignRole(Role::findOrCreate('admin', 'web'));
    $this->mock(FreeSwitchService::class)->shouldNotReceive('connect');
    $id = (string) Str::uuid();
    $key = 'pbx:consultation:'.$id;
    $record = ['id' => $id, 'tenant_id' => $tenant->id, 'actor_id' => $owner->id];
    Cache::put($key, $record);

    $prefix = match ($surface) {
        'web' => '/call-center/live/consultations/',
        'api' => '/api/v1/calls/consultations/',
        'mobile' => '/api/mobile/v1/operator/consultations/',
    };
    if ($surface === 'web') {
        $this->actingAs($other);
    } else {
        $this->withToken($other->createToken('operator fixture', $surface === 'mobile'
            ? ['mobile', 'mobile.calls.manage'] : ['calls.manage'])->plainTextToken);
    }

    $this->getJson($prefix.$id)->assertNotFound();
    $this->postJson($prefix.$id.'/cancel')->assertNotFound();
    $this->postJson($prefix.$id.'/complete')->assertNotFound();
    expect(Cache::get($key))->toBe($record);
})->with(['web', 'api', 'mobile'])->with([true, false]);

it('rejects a foreign consultation destination before opening ESL', function () {
    $tenant = Tenant::factory()->create();
    $actor = User::factory()->create(['tenant_id' => $tenant->id]);
    $actor->assignRole(Role::findOrCreate('admin', 'web'));
    $foreign = Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'enabled' => true]);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('connect');

    $token = $actor->createToken('operator fixture', ['calls.manage'])->plainTextToken;
    $this->withToken($token)->postJson('/api/v1/calls/'.Str::uuid().'/consultations', ['extension_id' => $foreign->id])
        ->assertNotFound();
});
