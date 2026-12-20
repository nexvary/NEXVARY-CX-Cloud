<?php

use App\Models\BillingAccount;
use App\Models\Domain;
use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\PBX\CallerPrivacy;
use App\Services\PBX\OutboundAdmission;
use Illuminate\Contracts\Console\Kernel;

if (! is_file('/.dockerenv') || getenv('DB_DATABASE') !== 'queue_lab' || getenv('DB_HOST') !== '/tmp' || getenv('APP_ENV') !== 'testing') {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$t = Tenant::factory()->create(['slug' => 'lab']);
Domain::create(['tenant_id' => $t->id, 'name' => 'lab.pbx', 'enabled' => true, 'type' => 'sip']);
$rates = RateTable::create(['name' => 'Lab', 'currency' => 'USD', 'enabled' => true]);
$rates->rates()->create(['prefix' => '2010', 'rate_per_minute' => '0.60', 'billing_increment' => 1]);
$a = BillingAccount::create(['tenant_id' => $t->id, 'name' => 'Lab', 'currency' => 'USD', 'type' => 'prepaid', 'balance' => '4.00', 'rate_table_id' => $rates->id, 'enabled' => true]);
$l = Extension::factory()->create(['tenant_id' => $t->id, 'number' => '109', 'enabled' => true]);
$password = bin2hex(random_bytes(16));
file_put_contents('/tmp/line', $password);
$l->forceFill(['sip_password' => hash('sha256', $password), 'billing_account_id' => $a->id])->save();
$g = Trunk::create(['tenant_id' => $t->id, 'name' => 'Lab', 'sip_host' => 'test.invalid', 'enabled' => true, 'caller_id_number' => '+12025550100'])->refresh();
$r = OutboundRoute::create(['tenant_id' => $t->id, 'name' => 'Lab', 'dial_pattern' => '^2010[0-9]{8}$', 'enabled' => true, 'trunk_id' => $g->id]);
$t->update(['settings' => ['outbound_policy' => ['reserve_spending' => true, 'maximum_seconds' => 45], 'outbound_identity_v1' => [$g->id => ['mode' => 'telnyx', 'binding' => CallerPrivacy::binding($g), 'lines' => [$l->id], 'routes' => [$r->id]]]]]);
$dir = '/tmp/fs/';
file_put_contents($dir.'bridge.lua', strtr(file_get_contents('resources/pbx/outbound-admission.lua'), ['__TENANT__' => $t->id, '__CREDENTIAL__' => OutboundAdmission::credential($t->id), '__ENDPOINT__' => OutboundAdmission::url()]));
file_put_contents($dir.'gateway', $g->id);
file_put_contents($dir.'route', $r->id);
file_put_contents($dir.'cdr', config('nexvary.freeswitch.cdr_secret'));
