<?php

use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\ManagedFusionPbxGateway;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class);

it('publishes the tenant outbound dispatcher from the usual route form', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => true]);
    expect(ManagedFusionPbxGateway::available())->toBeTrue();
    $tenantId = 'c35368f9-144d-4b7d-9530-83bd039032f0';
    $tenant = Tenant::find($tenantId) ?? Tenant::factory()->create(['id' => $tenantId]);
    $administrator = User::factory()->create(['tenant_id' => $tenant->id]);
    $administrator->assignRole(Role::findOrCreate('admin', 'web'));
    $foreign = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $foreign->assignRole(Role::findOrCreate('admin', 'web'));

    foreach ([
        ['8430a994-ccd1-4912-9e78-7b8827b7cd64', 5097, '15551230421', 10],
        ['b76c4033-1b41-4257-a7a3-fdc2660a947a', 5098, '15551230422', 20],
    ] as [$id, $port, $caller, $priority]) {
        $trunk = Trunk::forTenant($tenant->id)->find($id) ?? (new Trunk)->forceFill([
            'name' => 'Synthetic gateway '.$priority, 'id' => $id, 'tenant_id' => $tenant->id, 'sip_host' => '127.0.0.1', 'sip_port' => $port,
            'caller_id_number' => $caller, 'caller_id_name' => 'Fixture CX', 'caller_id_in_from' => true,
            'register' => false, 'auth_mode' => 'ip', 'enabled' => true,
        ]);
        if (!$trunk->exists) {
            $trunk->saveOrFail();
        }
        app(ManagedFusionPbxGateway::class)->publish($trunk);
        $form = [
            'name' => 'Isolated outbound '.$priority, 'dial_pattern' => '73(011)', 'trunk_prefix' => '15551230',
            'trunk_id' => $trunk->id, 'priority' => $priority, 'enabled' => true,
        ];
        $route = OutboundRoute::forTenant($tenant->id)->where('name', $form['name'])->first();
        $this->actingAs($administrator);
        $route ? $this->patch('/pbx/outbound-routes/'.$route->id, $form)->assertRedirect('/pbx/outbound-routes')
            : $this->post('/pbx/outbound-routes', $form)->assertRedirect('/pbx/outbound-routes');
        $route = OutboundRoute::forTenant($tenant->id)->where('name', $form['name'])->sole();
        $this->actingAs($foreign)->deleteJson('/pbx/outbound-routes/'.$route->id)->assertNotFound();
    }
})->skip(getenv('CX_FUSION_OUTBOUND_WEB_FIXTURE') !== 'isolated' || getenv('DB_DATABASE') !== 'cx_last_telephony');
