<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false, 'nexvary.freeswitch.manage_tenant_xml' => true]);
    $this->root = sys_get_temp_dir().'/nexvary-conference-'.Str::uuid();
    $this->tenant = Tenant::factory()->create();
    $this->other = Tenant::factory()->create();
    $this->actor = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $this->config = new FusionPbxConfigService($this->root);
    app()->instance(FusionPbxConfigService::class, $this->config);
    $this->domain = $this->tenant->sipDomain();
    $this->file = $this->root.'/dialplan/'.$this->domain.'/19-nexvary-internal-conference.xml';
    $this->config->ensureSipProfileTenantRouting($this->domain);
    $this->config->ensureSipProfileTenantRouting($this->other->sipDomain());
    $this->page = route('pbx.conference.index');
    $this->update = route('pbx.conference.update');
    $this->xml = function (string $domain, string $fragment = ''): string {
        return "<context name=\"{$domain}\"><extension name=\"nexvary-local-extension\"/>{$fragment}</context>";
    };
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('applies the authenticated dialplan only to the selected organization and removes it when disabled', function () {
    $switch = $this->partialMock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('module_exists mod_conference')->once()->andReturn('true');
    $switch->shouldReceive('api')->with('xml_locate dialplan context name '.$this->domain)->times(6)
        ->andReturnUsing(fn () => ($this->xml)($this->domain, is_file($this->file) ? (string) simplexml_load_file($this->file)->extension->asXML() : ''));
    $switch->shouldReceive('api')->with('reloadxml')->twice()->andReturn('+OK');

    $this->actingAs($this->actor)->get($this->page)->assertInertia(fn ($page) => $page
        ->component('PBX/Conference/Index')->where('enabled', false)->where('available', true));
    $this->patch($this->update, ['enabled' => true, 'tenant_id' => $this->other->id])->assertRedirect($this->page);
    expect($this->file)->toBeFile()
        ->and(glob($this->root.'/dialplan/'.$this->other->sipDomain().'/*conference*.xml'))->toBe([]);
    $rule = simplexml_load_file($this->file)->extension;
    expect((string) $rule->condition[1]['field'])->toBe('${sip_auth_realm}')
        ->and((string) $rule->condition[1]['expression'])->toBe('^'.preg_quote($this->domain).'$')
        ->and((string) $rule->condition[3]->action[0]['data'])->toBe('conference_max_members=12')
        ->and((string) $rule->condition[3]->action[2]['data'])->toBe('nexvary-'.$this->domain.'-${nexvary_conference_number}@default');

    $this->get($this->page)->assertInertia(fn ($page) => $page->where('enabled', true));
    $this->patch($this->update, ['enabled' => false])->assertRedirect($this->page);
    expect($this->file)->not->toBeFile();
});

it('restores the disabled configuration when the switch does not confirm the applied route', function () {
    $switch = $this->partialMock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('module_exists mod_conference')->once()->andReturn('true');
    $switch->shouldReceive('api')->with('xml_locate dialplan context name '.$this->domain)->twice()
        ->andReturn(($this->xml)($this->domain));
    $switch->shouldReceive('api')->with('reloadxml')->twice()->andReturn('+OK');

    $this->actingAs($this->actor)->patchJson($this->update, ['enabled' => true])->assertServiceUnavailable();
    expect($this->file)->not->toBeFile();
});

it('rejects unauthorized users and refuses an unavailable conference module', function () {
    $agent = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $switch = $this->partialMock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('xml_locate dialplan context name '.$this->domain)->once()
        ->andReturn(($this->xml)($this->domain));
    $switch->shouldReceive('api')->with('module_exists mod_conference')->once()->andReturn('false');

    $this->actingAs($agent)->patchJson($this->update, ['enabled' => true])->assertForbidden();
    $this->actingAs($this->actor)->patchJson($this->update, ['enabled' => true])->assertServiceUnavailable();
    expect($this->file)->not->toBeFile();
});
