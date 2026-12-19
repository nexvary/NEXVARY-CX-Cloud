<?php

use App\Models\InboundRoute;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\Flow\FlowCompiler;
use App\Services\PBX\Flow\FlowDrafts;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('links inbound traffic only to a workflow applied in the active organization context', function () {
    $directory = sys_get_temp_dir().'/workflow-inbound-'.Str::uuid();
    File::makeDirectory($directory);
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false, 'nexvary.freeswitch.conf_dir' => $directory]);
    $role = Role::findOrCreate('admin', 'web');
    $tenant = Tenant::factory()->create();
    $outside = Tenant::factory()->create();
    $actor = User::factory()->create(['tenant_id' => $tenant->id])->assignRole($role);
    $foreignActor = User::factory()->create(['tenant_id' => $outside->id])->assignRole($role);
    $drafts = app(FlowDrafts::class);
    $local = $drafts->create($tenant->id, $actor, 'Local draft workflow');
    $published = $drafts->create($tenant->id, $actor, 'Local published workflow');
    $foreign = $drafts->create($outside->id, $foreignActor, 'Foreign published workflow');
    foreach ([[$published, $tenant, $actor], [$foreign, $outside, $foreignActor]] as [$flow, $organization, $admin]) {
        $simulation = $flow->publications()->create(['version' => 1, 'domain' => $organization->sipDomain(),
            'kind' => 'publish', 'state' => 'applied', 'compiled_xml' => '<include/>', 'actor_id' => $admin->id]);
        $flow->forceFill(['applied_version' => 1, 'applied_publication_id' => $simulation->id])->save();
    }
    $this->mock(FreeSwitchService::class)->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $this->actingAs($actor);
    $data = ['name' => 'Synthetic incoming workflow', 'did' => '12025550183',
        'destination_type' => 'workflow', 'enabled' => true, 'priority' => 10];

    try {
        $this->get('/pbx/inbound-routes/create')->assertInertia(fn ($page) => $page->component('PBX/Routes/Form')
            ->has('workflows', 1)->where('workflows.0.id', $published->id));
        $this->postJson('/pbx/inbound-routes', $data + ['destination' => $foreign->id])
            ->assertUnprocessable()->assertJsonValidationErrors('destination');
        $this->postJson('/pbx/inbound-routes', $data + ['destination' => $local->id])
            ->assertUnprocessable()->assertJsonValidationErrors('destination');
        $this->assertDatabaseCount('inbound_routes', 0);
        $this->post('/pbx/inbound-routes', $data + ['destination' => $published->id])->assertRedirect();
        $stored = InboundRoute::forTenant($tenant->id)->sole();
        expect($stored->destination)->toBe($published->id);
        $xml = File::get("$directory/dialplan/public/nexvary-inbound-{$stored->id}.xml");
        expect($xml)->toContain(FlowCompiler::entry($published->id).' XML '.$tenant->sipDomain())
            ->not->toContain($foreign->id);
    } finally {
        File::deleteDirectory($directory);
    }
});
