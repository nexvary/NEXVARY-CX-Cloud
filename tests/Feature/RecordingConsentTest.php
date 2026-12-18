<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\RecordingConsentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('limits recording policy to the tenant and activates only after a successful switch reload on writable storage', function () {
    $root = sys_get_temp_dir().'/nx-consent-test-'.Str::uuid();
    $storage = $root.'/media';
    config(['nexvary.installed' => true, 'nexvary.freeswitch.manage_tenant_xml' => true, 'nexvary.freeswitch.recordings_dir' => $storage]);
    $tenant = Tenant::factory()->create(['status' => 'active']);
    $otherTenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $staff = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1002', 'enabled' => true]);
    $foreign = Extension::factory()->create(['tenant_id' => $otherTenant->id, 'number' => '1002', 'enabled' => true]);
    $domain = $tenant->sipDomain();
    $writer = new FusionPbxConfigService($root.'/pbx');
    app()->instance(FusionPbxConfigService::class, $writer);
    $writer->writeExtensionConfig($extension, 'synthetic-consent-fixture', $domain);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('reloadxml')->times(7)
        ->andReturn('+OK [Success]', '+OK [XML error]', '+OK [Success]', '+OK [Success]', '+OK [Success]');
    $url = route('call_center.recordings.consent');
    $dialplan = $root.'/pbx/dialplan/'.$domain.'/20-nexvary-recording-consent.xml';
    $header = 'RIFF'.pack('V', 16036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
        .'data'.pack('V', 16000);
    $wave = $header.str_repeat(pack('v*', 0, 12000, 0, -12000), 2000);
    $notice = fn () => UploadedFile::fake()->createWithContent('synthetic.wav', $wave);

    try {
        $this->actingAs($staff)->post($url, ['extension_id' => $extension->id, 'notice' => $notice()])->assertForbidden();
        $this->actingAs($admin)->post($url, ['extension_id' => $foreign->id, 'notice' => $notice()])->assertNotFound();
        $this->post($url, ['extension_id' => $extension->id, 'notice' => UploadedFile::fake()->createWithContent('invalid.wav', 'invalid')])
            ->assertSessionHasErrors('notice');
        foreach ([$header.str_repeat("\0", 16000), $header.str_repeat("\x20", 16000),
            substr_replace($wave, pack('V', 16037), 4, 4).'x'] as $bad) {
            $this->post($url, ['extension_id' => $extension->id, 'notice' => UploadedFile::fake()->createWithContent('notice.wav', $bad)])
                ->assertSessionHasErrors('notice');
        }
        $this->post($url, ['extension_id' => $extension->id, 'notice' => $notice()])->assertRedirect();
        expect($tenant->fresh()->settings[RecordingConsentService::SETTING]['active'])->toBeFalse()
            ->and(File::exists($dialplan))->toBeFalse();

        $this->artisan('nexvary:pbx:apply-recording-consent')->assertFailed();
        expect(File::exists($dialplan))->toBeFalse();
        File::ensureDirectoryExists($storage, 0700);
        $this->artisan('nexvary:pbx:apply-recording-consent')->assertFailed();
        expect(File::exists($dialplan))->toBeFalse();
        $this->artisan('nexvary:pbx:apply-recording-consent')->assertSuccessful();
        expect($tenant->fresh()->settings[RecordingConsentService::SETTING]['active'])->toBeTrue()
            ->and(File::get($dialplan))->toContain('FILE PLAYED', 'RECORD_BRIDGE_REQ=true', 'execute_on_post_bridge');
        $this->post($url, ['extension_id' => $extension->id, 'notice' => $notice()])->assertRedirect();
        expect($tenant->fresh()->settings[RecordingConsentService::SETTING]['active'])->toBeTrue();
        $this->post($url, ["extension_id" => $extension->id, "manual" => true])->assertRedirect();
        $this->artisan("nexvary:pbx:apply-recording-consent")->assertSuccessful();
        $manual = File::get($dialplan);
        expect(simplexml_load_string($manual))->not->toBeFalse();
        expect($manual)->toContain("nexvary_manual_mode=true", "bind_digit_action", "nexvary-recording-queue", "RECORD_STEREO=true",
            'application="record_session_mask"', 'application="record_session_unmask"', 'nexvary-recording-mask XML', 'nexvary-recording-unmask XML');
        $this->post($url, ['extension_id' => null])->assertRedirect();
        expect(isset($tenant->fresh()->settings[RecordingConsentService::SETTING]))->toBeFalse()
            ->and(File::exists($dialplan))->toBeFalse()
            ->and(File::exists($writer->recordingNoticePath($domain)))->toBeFalse();
    } finally {
        File::deleteDirectory($root);
    }
});
