<?php
use App\Models\{Extension, Tenant};
use App\Services\PBX\{RecordingConsentService, FusionPbxConfigService};

if (PHP_SAPI !== 'cli' || !is_file('/.dockerenv') || getenv('DB_DATABASE') !== 'queue_lab' || getenv('DB_HOST') !== '/tmp') exit(2);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
$service = app(RecordingConsentService::class);
$writer = app(FusionPbxConfigService::class);
$wave = 'RIFF'.pack('V', 16036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
    .'data'.pack('V', 16000).str_repeat(pack('vv', 1000, 64000), 4000);
if (!is_dir('/tmp/fs/recordings')) mkdir('/tmp/fs/recordings', 0770);
foreach (['east' => 4101, 'west' => 4102] as $slug => $line) {
    $tenant = Tenant::where('slug', $slug)->first();
    if (!$tenant) {
        $tenant = Tenant::factory()->create(['slug' => $slug, 'status' => 'active']);
        $realm = $tenant->sipDomain();
        foreach ([4101,4102] as $number) {
            $ext = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => (string) $number, 'enabled' => true]);
            $writer->writeExtensionConfig($ext, bin2hex(random_bytes(16)), $realm);
        }
        file_put_contents("/tmp/fs/dialplan/$realm/90-lab.xml", <<<'XML'
<include>
<extension name="fixture-peer">
<condition field="destination_number" expression="^(410[12])$">
<action application="bridge" data="[dialed_user=$1,dialed_domain=${domain_name}]sofia/external/$1@127.0.0.1:${peer_port}"/>
</condition></extension>
</include>

XML);
    } elseif ($slug === 'east' && getenv('CHANGE') === '1') {
        $line = 4102;
    }
    $id = Extension::forTenant($tenant->id)->where('number', $line)->sole()->id;
    $service->configure($tenant, $id, $wave);
    if (!$service->apply($tenant)) exit(3);
    echo "$slug applied $line\n";
}
