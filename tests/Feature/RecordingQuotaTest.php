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

it('pauses new native recordings at the tenant quota and resumes without deleting existing media', function () {
    $root = sys_get_temp_dir().'/nx-quota-test-'.Str::uuid();
    $storage = $root.'/media';
    config(['nexvary.freeswitch.admission_url' => 'http://127.0.0.1', 'nexvary.freeswitch.fusionpbx' => false, 'nexvary.installed' => true, 'nexvary.freeswitch.manage_tenant_xml' => true, 'nexvary.freeswitch.recordings_dir' => $storage]);
    $tenant = Tenant::factory()->create(['status' => 'active']);
    $otherTenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $staff = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1002', 'enabled' => true]);
    $domain = $tenant->sipDomain();
    $writer = new FusionPbxConfigService($root.'/pbx');
    app()->instance(FusionPbxConfigService::class, $writer);
    $writer->writeExtensionConfig($extension, 'synthetic-consent-fixture', $domain);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('reloadxml')->andReturn('+OK [Success]');
    $url = route('call_center.recordings.consent');
    $dialplan = $root.'/pbx/dialplan/'.$domain.'/20-nexvary-recording-consent.xml';
    $header = 'RIFF'.pack('V', 16036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
        .'data'.pack('V', 16000);
    $wave = $header.str_repeat(pack('v*', 0, 12000, 0, -12000), 2000);
    $notice = fn () => UploadedFile::fake()->createWithContent('synthetic.wav', $wave);
    $quota = route('call_center.recordings.quota');
    $listing = route('call_center.recordings');
    $apply = 'nexvary:pbx:apply-recording-consent';

    try {
        $otherSettings = $otherTenant->settings;
        File::ensureDirectoryExists($storage.'/'.$otherTenant->id, 0700);
        $foreign = $storage.'/'.$otherTenant->id.'/'.Str::uuid().'.wav';
        file_put_contents($foreign, str_repeat($wave, 70));

        $this->actingAs($staff)->patch($quota, ['limit_mib' => 1])->assertForbidden();
        $this->get($listing)->assertInertia(fn ($page) => $page->where('recording_quota', null));
        $this->actingAs($admin);
        foreach ([0, 1048577, 0.5, 'bad'] as $invalid) {
            $this->patchJson($quota, ['limit_mib' => $invalid])->assertJsonValidationErrors('limit_mib');
        }
        $this->patch($quota, ['limit_mib' => 1, 'tenant_id' => $otherTenant->id])->assertRedirect();
        expect($otherTenant->fresh()->settings)->toBe($otherSettings);
        $this->get($listing)->assertInertia(fn ($page) => $page
            ->where('recording_quota.used_bytes', 0)->where('recording_quota.limit_mib', 1));

        $this->post($url, ['extension_id' => $extension->id, 'notice' => $notice()])->assertRedirect();
        $this->artisan($apply)->assertSuccessful();
        $path = $storage.'/'.$tenant->id.'/'.Str::uuid().'.wav';
        file_put_contents($path, str_repeat('a', 943718));
        $this->get($listing)->assertInertia(fn ($page) => $page->where('recording_quota.status', 'ok'));
        file_put_contents($path, 'b', FILE_APPEND);
        $this->get($listing)->assertInertia(fn ($page) => $page
            ->where('recording_quota.used_bytes', 943719)->where('recording_quota.status', 'warning'));
        $sealing = $path.'.'.str_repeat('a', 24).'.tmp';
        file_put_contents($sealing, str_repeat('s', 1048576 - 943719));
        $this->get($listing)->assertInertia(fn ($page) => $page
            ->where('recording_quota.used_bytes', 1048576)->where('recording_quota.status', 'full'));
        unlink($sealing);
        $this->artisan($apply)->assertSuccessful();
        expect(File::exists($dialplan))->toBeTrue();

        file_put_contents($path, str_repeat('c', 1048576 - 943719), FILE_APPEND);
        $digest = hash_file('sha256', $path);
        $this->get($listing)->assertInertia(fn ($page) => $page->where('recording_quota.status', 'full'));
        $this->artisan($apply)->assertSuccessful();
        expect($tenant->fresh()->settings[RecordingConsentService::SETTING]['active'])->toBeFalse()
            ->and(File::exists($dialplan))->toBeFalse()
            ->and(File::get($writer->recordingNoticePath($domain)))->toBe($wave)
            ->and(hash_file('sha256', $path))->toBe($digest);

        $this->patch($quota, ['limit_mib' => 2])->assertRedirect();
        $this->artisan($apply)->assertSuccessful();
        expect(File::exists($dialplan))->toBeTrue();
        $guard = dirname($dialplan).'/nexvary-recording-reservation.lua';
        expect(File::get($dialplan))->toContain('application="lua"')->not->toContain('application="record_session"')
            ->and(File::get($guard))->toContain('http://127.0.0.1/webhooks/freeswitch/recording-reservation')->not->toContain('__TOKEN__');
        $link = $storage.'/'.$tenant->id.'/'.Str::uuid().'.wav';
        link($foreign, $link);
        $this->get($listing)->assertInertia(fn ($page) => $page
            ->where('recording_quota.status', 'unavailable')->where('recording_quota.used_bytes', null));
        unlink($link);
        symlink($foreign, $link);
        $this->get($listing)->assertInertia(fn ($page) => $page
            ->where('recording_quota.status', 'unavailable')->where('recording_quota.used_bytes', null));
        $this->artisan($apply)->assertFailed();
        expect(File::exists($dialplan))->toBeFalse();
        unlink($link);
        $this->patch($quota, ['limit_mib' => null])->assertRedirect();
        $this->get($listing)->assertInertia(fn ($page) => $page->where('recording_quota.status', 'unlimited'));
        $this->artisan($apply)->assertSuccessful();
        expect(File::exists($dialplan))->toBeTrue();

        config(['nexvary.freeswitch.fusionpbx' => true]);
        $this->patch($quota, ['limit_mib' => 2])->assertForbidden();
        $this->get($listing)->assertInertia(fn ($page) => $page->where('recording_quota', null));
    } finally {
        File::deleteDirectory($root);
    }
});

it('admits one bounded stereo capture at the quota edge and releases interrupted captures', function () {
    $root = sys_get_temp_dir().'/nx-record-edge-'.Str::uuid();
    config(['nexvary.freeswitch.fusionpbx' => false, 'nexvary.freeswitch.manage_tenant_xml' => true,
        'nexvary.freeswitch.recordings_dir' => $root]);
    $tenant = Tenant::factory()->create(['status' => 'active', 'settings' => [
        'recording_quota_mib' => 1, RecordingConsentService::SETTING => ['active' => true],
    ]]);
    $quota = app(\App\Services\PBX\RecordingQuota::class);
    $directory = $root.'/'.$tenant->id;
    File::ensureDirectoryExists($directory, 0700);
    $url = '/webhooks/freeswitch/recording-reservation';
    $call = (string) Str::uuid();
    $data = ['tenant' => $tenant->id, 'call' => $call, 'token' => hash_hmac('sha256', 'recording:'.$tenant->id, app('encrypter')->getKey())];
    try {
        $this->post($url, ['tenant' => Tenant::factory()->create()->id] + $data)->assertForbidden();
        $this->post($url, ['call' => '../bad'] + $data)->assertForbidden();
        $this->post($url, $data)->assertOk()->assertContent('NX-RECORD:14');
        $this->post($url, $data)->assertForbidden();
        $next = ['call' => (string) Str::uuid()] + $data;
        $this->post($url, $next)->assertForbidden();
        $quota->release($tenant, $call);
        $this->post($url, $next)->assertOk();
        $this->travel(6)->minutes();
        $this->post($url, $data)->assertOk();
        file_put_contents("$directory/$call.wav", str_repeat('a', 1000000));
        $quota->release($tenant, $call);
        $this->post($url, $next)->assertForbidden();
        expect($quota->summary($tenant->fresh())['used_bytes'])->toBe(1000000);
    } finally {
        File::deleteDirectory($root);
    }
});
