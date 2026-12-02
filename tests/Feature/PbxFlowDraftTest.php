<?php

use App\Models\BusinessHours;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $this->tenant = Tenant::factory()->create();
    $this->foreign = Tenant::factory()->create();
    $role = Role::findOrCreate('admin', 'web');
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole($role);
    $this->foreignAdmin = User::factory()->create(['tenant_id' => $this->foreign->id])->assignRole($role);
    $this->base = '/pbx/flow-data';
});

it('saves independent draft versions and simulates tenant working hours without altering history', function () {
    $extension = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001', 'enabled' => true]);
    $schedule = BusinessHours::create(['tenant_id' => $this->tenant->id, 'name' => 'Synthetic hours', 'enabled' => true,
        'timezone' => 'Africa/Cairo', 'holidays' => ['2026-12-07'],
        'schedule' => [['day' => '2-6', 'open_time' => '09:00', 'close_time' => '17:00:00']]]);
    $this->actingAs($this->admin);
    $created = $this->postJson($this->base, ['name' => 'Synthetic flow'])->assertCreated()->assertJsonPath('draft_version', 1);
    $id = $created->json('id');
    $url = $this->base.'/'.$id;
    $this->postJson($url.'/revisions', ['version' => 1])->assertOk()->assertJsonPath('graph.nodes.1.type', 'hangup');
    $draft = ['version' => 1, 'name' => 'Business calls', 'graph' => ['version' => 1, 'start' => 'start', 'nodes' => [
        ['id' => 'start', 'type' => 'trigger', 'next' => 'hours', 'x' => 20, 'y' => 10],
        ['id' => 'hours', 'type' => 'schedule', 'resource' => $schedule->id, 'next' => 'staff', 'otherwise' => 'end'],
        ['id' => 'staff', 'type' => 'extension', 'resource' => $extension->id],
        ['id' => 'end', 'type' => 'hangup'],
    ]]];
    $this->patchJson($url, $draft)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('draft_version', 2)->assertJsonPath('draft.nodes.0.x', 20);
    $this->patchJson($url, $draft)->assertOk()->assertJsonPath('draft_version', 2);
    $this->patchJson($url, array_replace($draft, ['name' => 'Stale change']))->assertConflict();
    $this->postJson($url.'/revisions', ['version' => 1])->assertConflict();
    $this->postJson($url.'/revisions', ['version' => 2])->assertOk()->assertJsonPath('graph.nodes.1.type', 'schedule');
    $this->postJson($url.'/revisions', ['version' => 2])->assertOk();
    $this->getJson($url.'/revisions')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.version', 2);
    $this->getJson($url.'/revisions/1')->assertOk()->assertJsonPath('name', 'Synthetic flow')->assertJsonPath('graph.nodes.1.type', 'hangup');
    $this->getJson($url.'/revisions/2147483648')->assertNotFound();
    $this->getJson($this->base.'/resources?type=extension&search=100')->assertOk()->assertJsonPath('data.0.label', '1001');

    $this->postJson($url.'/preview', ['arrival' => '2026-12-08T07:00:00Z'])->assertOk()
        ->assertJsonPath('path', ['start', 'hours', 'staff'])->assertJsonPath('resource', $extension->id);
    $this->postJson($url.'/preview', ['arrival' => '2026-12-08T17:00:00+02:00'])->assertOk()
        ->assertJsonPath('destination', 'hangup');
    $this->postJson($url.'/preview', ['arrival' => '2026-12-07T09:00:00+02:00'])->assertOk()
        ->assertJsonPath('path', ['start', 'hours', 'end']);
    $this->postJson($url.'/preview', ['arrival' => 'tomorrow'])->assertUnprocessable()->assertJsonValidationErrors('arrival');
});

it('rejects foreign resources, invalid branches and cycles before saving a draft', function () {
    $this->actingAs($this->admin);
    $id = $this->postJson($this->base, ['name' => 'Synthetic flow'])->assertCreated()->json('id');
    $url = $this->base.'/'.$id;
    $extension = Extension::factory()->create(['tenant_id' => $this->foreign->id, 'enabled' => true]);
    $draft = ['version' => 1, 'name' => 'Example', 'graph' => ['version' => 1, 'start' => 'start', 'nodes' => [
        ['id' => 'start', 'type' => 'trigger', 'next' => 'end'],
        ['id' => 'end', 'type' => 'extension', 'resource' => $extension->id],
    ]]];
    $this->patchJson($url, $draft)->assertUnprocessable()->assertJsonValidationErrors('graph.nodes.1.resource');
    unset($draft['graph']['nodes'][1]['resource']);
    $draft['graph']['nodes'][1]['type'] = 'hangup';
    $draft['graph']['nodes'][0]['next'] = 'start';
    $this->patchJson($url, $draft)->assertUnprocessable()->assertJsonValidationErrors('graph.nodes');
    $draft['graph']['nodes'][0]['next'] = 'missing';
    $this->patchJson($url, $draft)->assertUnprocessable()->assertJsonValidationErrors('graph.nodes.0.next');
    $draft['graph']['nodes'][0]['next'] = 'end';
    $draft['graph']['nodes'][1]['data'] = 'unrecognized';
    $this->patchJson($url, $draft)->assertUnprocessable()->assertJsonValidationErrors('graph.nodes.1');
    unset($draft['graph']['nodes'][1]['data']);
    $draft['graph']['nodes'][] = ['id' => 'unused', 'type' => 'hangup'];
    $this->patchJson($url, $draft)->assertUnprocessable()->assertJsonValidationErrors('graph.nodes');
    $this->getJson($url)->assertOk()->assertJsonPath('draft_version', 1);

    $this->actingAs($this->foreignAdmin)->getJson($url)->assertNotFound();
    $this->patchJson($url, $draft)->assertNotFound();
    $this->getJson($url.'/revisions')->assertNotFound();
    $this->getJson($this->base)->assertOk()->assertJsonCount(0, 'data');
    $agent = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->actingAs($agent)->getJson($url)->assertForbidden();
});
