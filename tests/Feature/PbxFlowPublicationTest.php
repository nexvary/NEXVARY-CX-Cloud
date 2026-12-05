<?php

use App\Models\PbxFlow;
use App\Models\PbxFlowPublication;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\Flow\FlowCompiler;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('applies reviewed revisions idempotently, restores a rejected update and verifies an explicit rollback', function () {
    $root = sys_get_temp_dir().'/workflow-publish-'.Str::uuid();
    File::makeDirectory($root);
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false, 'nexvary.freeswitch.conf_dir' => $root]);
    $tenant = Tenant::factory()->create(['status' => 'active']);
    $role = Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create(['tenant_id' => $tenant->id])->assignRole($role);
    $foreign = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id])->assignRole($role);
    $this->actingAs($admin);
    $draft = $this->postJson('/pbx/flow-data', ['name' => 'Switch workflow'])->assertCreated()->json();
    $url = '/pbx/flow-data/'.$draft['id'];
    $domain = $tenant->sipDomain();
    $file = "$root/dialplan/$domain/nexvary-flow-{$draft['id']}.xml";
    $loaded = null;
    $reject = null;
    $reloads = 0;
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('reloadDialplan')->andReturnUsing(function () use ($file, &$loaded, &$reject, &$reloads): bool {
        $reloads++;
        $candidate = File::exists($file) ? File::get($file) : null;
        if ($reject === null || !str_contains($candidate ?? '', 'nexvary_flow_operation='.$reject)) {
            $loaded = $candidate;
        }

        return true;
    });
    $switch->shouldReceive('flowDialplanMatches')->withArgs(fn ($zone, $id) => $zone === $domain && $id === $draft['id'])
        ->andReturnUsing(function ($zone, $id, $version, $operation) use (&$loaded): bool {
            return $version === null ? $loaded === null
                : str_contains($loaded ?? '', 'nexvary_flow_revision='.$version.'"')
                    && str_contains($loaded ?? '', 'nexvary_flow_operation='.$operation.'"');
        });

    $request = fn (int $version, bool $rollback = false) => [
        'version' => $version, 'operation' => (string) Str::uuid(), 'rollback' => $rollback, 'current_password' => 'password',
    ];
    $publish = fn (array $payload) => $this->postJson($url.'/publication', $payload);
    try {
        $first = $request(1);
        $publish(array_replace($first, ['current_password' => 'invalid']))->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
        $publish($first)->assertNotFound();
        expect($reloads)->toBe(0);

        $this->postJson($url.'/revisions', ['version' => 1])->assertOk();
        $this->actingAs($foreign);
        $publish($first)->assertNotFound();
        $this->actingAs($admin);
        $publish($first)->assertOk()->assertJsonPath('state', 'applied')->assertJsonMissingPath('compiled_xml');
        $initial = File::get($file);
        expect($initial)->toContain(FlowCompiler::entry($draft['id']), 'nexvary_flow_revision=1', 'hangup');
        $publish($first)->assertOk()->assertJsonPath('id', $first['operation']);
        expect($reloads)->toBe(1);

        PbxFlowPublication::findOrFail($first['operation'])->forceFill(['state' => 'pending', 'created_at' => now()->subMinutes(11)])->save();
        PbxFlow::forTenant($tenant->id)->whereKey($draft['id'])->update(['applied_version' => null, 'applied_publication_id' => null]);
        $this->artisan('nexvary:pbx:recover-call-flows')->assertSuccessful();
        $this->getJson($url)->assertJsonPath('applied_version', null);
        $this->artisan('nexvary:pbx:recover-call-flows', ['--include-stale' => true])->assertSuccessful();
        expect($reloads)->toBe(1);
        $this->getJson($url)->assertJsonPath('applied_version', 1);

        $this->patchJson($url, ['version' => 1, 'name' => 'Updated workflow', 'graph' => $draft['draft']])->assertOk();
        $this->postJson($url.'/revisions', ['version' => 2])->assertOk();
        $second = $request(2);
        $reject = $second['operation'];
        $publish($second)->assertServiceUnavailable();
        expect(File::get($file))->toBe($initial);
        expect(PbxFlowPublication::findOrFail($second['operation'])->state)->toBe('failed');
        $this->getJson($url)->assertJsonPath('draft_version', 2)->assertJsonPath('applied_version', 1);

        $this->travel(2)->minutes();
        $publish($request(2))->assertOk()->assertJsonPath('version', 2);
        $publish($request(1, true))->assertOk()->assertJsonPath('kind', 'rollback');
        $this->getJson($url)->assertJsonPath('draft_version', 2)->assertJsonPath('applied_version', 1);
    } finally {
        File::deleteDirectory($root);
    }
});

it('rejects missing or invalid switch credentials before opening an administrative connection', function () {
    $listener = stream_socket_server('tcp://127.0.0.1:0');
    expect($listener)->toBeResource();
    $port = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
    try {
        config(['nexvary.freeswitch.host' => '127.0.0.1', 'nexvary.freeswitch.esl_port' => $port]);
        foreach ([false, true] as $delegated) {
            config(['nexvary.freeswitch.fusionpbx' => $delegated]);
            foreach ([null, '', 'short', "synthetic\ninvalid"] as $invalid) {
                config(['nexvary.freeswitch.esl_password' => $invalid]);
                expect(FreeSwitchService::make()->connect())->toBeFalse();
                $read = [$listener];
                $write = $except = [];
                expect(stream_select($read, $write, $except, 0, 0))->toBe(0);
            }
        }
    } finally {
        fclose($listener);
    }
});
