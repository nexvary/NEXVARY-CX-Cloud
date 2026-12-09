<?php

use App\Models\CallRecord;
use App\Models\Did;
use App\Models\InboundRoute;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('authors inbound routes and DID bindings through CX and enforces the managed CDR scope', function () {
    config([
        'nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => true,
        'nexvary.freeswitch.cdr_secret' => 'isolated-test-only',
    ]);
    $tenant = Tenant::factory()->create(['id' => 'c35368f9-144d-4b7d-9530-83bd039032f0']);
    $other = Tenant::factory()->create();
    $administrator = User::factory()->create(['tenant_id' => $tenant->id]);
    $foreignAdministrator = User::factory()->create(['tenant_id' => $other->id]);
    $role = Role::findOrCreate('admin', 'web');
    $administrator->assignRole($role);
    $foreignAdministrator->assignRole($role);
    $extension = '06393f26-9a38-4c80-8754-90bff3d138cd';
    $route = null;
    $did = null;
    try {
        $this->actingAs($administrator)->get('/pbx/dids/create')->assertInertia(fn (Assert $page) => $page
            ->component('PBX/DIDs/Form')->where('destinations.extension.0.id', $extension));
        $routeData = [
            'name' => 'Isolated route', 'did' => '15551230034', 'destination_type' => 'extension',
            'destination' => '2601', 'priority' => 20, 'enabled' => true,
        ];
        $this->post('/pbx/inbound-routes', $routeData)->assertRedirect('/pbx/inbound-routes');
        $route = InboundRoute::forTenant($tenant->id)->sole();
        $this->actingAs($foreignAdministrator)->deleteJson('/pbx/inbound-routes/'.$route->id)->assertNotFound();
        $this->actingAs($administrator)->patchJson('/pbx/inbound-routes/'.$route->id,
            array_replace($routeData, ['destination' => '2602']))->assertServiceUnavailable();
        expect($route->fresh()->destination)->toBe('2601');
        $this->post('/pbx/dids', [
            'number' => '+15551230035', 'destination_type' => 'extension', 'destination_id' => $extension, 'enabled' => true,
        ])->assertRedirect('/pbx/dids');
        $did = Did::forTenant($tenant->id)->sole();
        $this->actingAs($foreignAdministrator)->deleteJson('/pbx/dids/'.$did->id)->assertNotFound();
        $this->actingAs($administrator)->patch('/pbx/dids/'.$did->id, [
            'number' => '+15551230035', 'destination_type' => 'extension', 'destination_id' => $extension, 'enabled' => false,
        ])->assertRedirect('/pbx/dids');

        $uuid = Str::uuid();
        $xml = <<<XML
        <cdr><variables>
        <uuid>{$uuid}</uuid><direction>inbound</direction>
        <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch><end_epoch>1795944959</end_epoch>
        <duration>7</duration><billsec>7</billsec><destination_number>2601</destination_number>
        <nexvary_tenant_id>{$tenant->id}</nexvary_tenant_id>
        <nexvary_fusionpbx_inbound_context>closure-wire.example.test</nexvary_fusionpbx_inbound_context>
        <nexvary_fusionpbx_did>15551230034</nexvary_fusionpbx_did>
        </variables></cdr>
        XML;
        $send = fn (string $body) => $this->call('POST', route('webhooks.freeswitch.cdr'), [], [], [], [
            'CONTENT_TYPE' => 'text/xml', 'HTTP_AUTHORIZATION' => 'Basic '.base64_encode('nexvary:isolated-test-only'),
        ], $body);
        $send(str_replace('closure-wire.example.test', 'closure-peer.example.test', $xml))->assertUnprocessable();
        $send($xml)->assertOk();
        $send($xml)->assertOk();
        $record = CallRecord::forTenant($tenant->id)->sole();
        expect($record->direction)->toBe('inbound')->and($record->destination_number)->toBe('15551230034');
        expect(CallRecord::forTenant($other->id)->exists())->toBeFalse();

        // A fresh A-leg CDR captured from a synthetic call in this matched lab.
        $capture = getenv('CX_FUSION_INBOUND_CDR');
        if (is_string($capture) && $capture !== '') {
            $native = file_get_contents($capture);
            $send($native)->assertOk();
            $send($native)->assertOk();
            expect(CallRecord::forTenant($tenant->id)->where('destination_number', '15551230039')->sole()->direction)
                ->toBe('inbound');
            expect(CallRecord::forTenant($other->id)->exists())->toBeFalse();
        }
    } finally {
        $this->actingAs($administrator);
        if ($did) {
            $this->deleteJson('/pbx/dids/'.$did->id)->assertNoContent();
        }
        if ($route) {
            $this->deleteJson('/pbx/inbound-routes/'.$route->id)->assertNoContent();
        }
    }
})->skip(getenv('CX_FUSION_INBOUND_WEB_FIXTURE') !== 'isolated' || getenv('DB_DATABASE') !== 'cx_05_inbound_web');
