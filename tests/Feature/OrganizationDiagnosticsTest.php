<?php

use App\Models\PbxFaxJob;
use App\Models\PbxFlow;
use App\Models\PbxFlowPublication;
use App\Models\SmsConversation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('exports organization operational counts without identifiers, content or foreign activity', function () {
    config(['nexvary.installed' => true]);
    $own = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $role = Role::findOrCreate('admin', 'web');
    $actor = User::factory()->create(['tenant_id' => $own->id])->assignRole($role);
    $other = User::factory()->create(['tenant_id' => $foreign->id])->assignRole($role);
    $member = User::factory()->create(['tenant_id' => $own->id]);
    foreach ([[$own, 'queued', now()], [$own, 'failed', now()->subHours(2)],
        [$own, 'failed', now()->subDays(2)], [$foreign, 'uncertain', now()]] as [$tenant, $state, $time]) {
        $fax = PbxFaxJob::create(['tenant_id' => $tenant->id, 'pages' => 1, 'sha256' => hash('sha256', 'synthetic fax'), 'state' => $state]);
        DB::table('pbx_fax_jobs')->where('id', $fax->id)->update(['updated_at' => $time]);
    }
    foreach ([[$own, '12025550175', 'failed', 'pending'], [$foreign, '12025550176', 'queued', 'failed']] as [$tenant, $number, $messageState, $workflowState]) {
        $conversation = SmsConversation::create(['tenant_id' => $tenant->id, 'did_number' => '12025550100', 'contact_number' => $number]);
        $conversation->messages()->create(['direction' => 'outbound', 'status' => $messageState, 'body' => 'private example message']);
        $flow = PbxFlow::create(['tenant_id' => $tenant->id, 'name' => 'Synthetic workflow', 'draft' => [], 'draft_version' => 1]);
        PbxFlowPublication::create(['id' => Str::uuid()->toString(), 'pbx_flow_id' => $flow->id, 'version' => 1,
            'domain' => $tenant->sipDomain(), 'kind' => 'publish', 'state' => $workflowState, 'compiled_xml' => '<include/>']);
    }

    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('probe')->once()->andReturn(false);
    $switch->shouldReceive('disconnect')->once();
    $this->actingAs($actor)->get(route('admin.show', 'maintenance'))->assertInertia(fn ($page) => $page
        ->where('checks.freeswitch', false)->where('organizationDiagnostics.fax.queued', 1)
        ->where('organizationDiagnostics.fax.failed', 1)->where('organizationDiagnostics.fax.uncertain', 0)
        ->where('organizationDiagnostics.messaging.failed', 1)->where('organizationDiagnostics.messaging.queued', 0)
        ->where('organizationDiagnostics.workflows.pending', 1)->where('organizationDiagnostics.workflows.failed', 0));

    $url = route('admin.diagnostics.export');
    $result = $this->get($url)->assertOk()->assertDownload('organization-diagnostics.json')
        ->assertHeader('Cache-Control', 'no-store, private')->streamedContent();
    $data = json_decode($result, true, flags: JSON_THROW_ON_ERROR);
    expect(array_keys($data))->toBe(['collected_at', 'fax', 'messaging', 'workflows']);
    expect($data['fax'])->toMatchArray(['queued' => 1, 'failed' => 1, 'uncertain' => 0]);
    expect($result)->not->toContain($own->id, $foreign->id, 'private example message', '12025550100', 'compiled_xml');

    $theirs = json_decode($this->actingAs($other)->get($url)->assertOk()->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
    expect($theirs['fax'])->toMatchArray(['queued' => 0, 'failed' => 0, 'uncertain' => 1])
        ->and($theirs['workflows'])->toBe(['pending' => 0, 'failed' => 1]);
    $this->actingAs($member)->get($url)->assertForbidden();
});
