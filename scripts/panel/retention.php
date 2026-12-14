<?php

// Read on stdin as the app account. Emit only an in-memory comparison digest.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!(gethostname() === 'cx-isolated' && rtrim(config('app.url'), '/') === 'https://pbx.nexvary.test')
    && !($app->environment('testing') && config('database.connections.pgsql.database') === 'cx_test')) {
    throw new RuntimeException('Disposable guest only.');
}
if (($argv[1] ?? '') === 'phone') {
    if (gethostname() !== 'cx-isolated' || config('nexvary.phone_tenant')) {
        throw new RuntimeException('Only the unconfigured disposable guest is eligible.');
    }
    $fixture = DB::transaction(function () {
        $tenant = DB::table('tenants')->where('slug', 'panel-lab')->sole();
        $data = ['tenant' => $tenant->id];
        foreach (['109', '110'] as $number) {
            $data[$number] = Str::random(32);
            $count = DB::table('extensions')->where('tenant_id', $tenant->id)->where('number', $number)
                ->where('enabled', false)->update(['enabled' => true, 'sip_password' => hash('sha256', $data[$number])]);
            if ($count !== 1) {
                throw new RuntimeException('Synthetic extension unavailable.');
            }
        }
        // HTTP preview only. No SIP registration or call leaves this guest.
        $data['gateway'] = (string) Str::uuid();
        $data['route'] = (string) Str::uuid();
        DB::table('trunks')->insert(['id' => $data['gateway'], 'tenant_id' => $tenant->id, 'name' => 'Preview lab',
            'sip_host' => 'preview.invalid', 'enabled' => true, 'register' => false]);
        DB::table('outbound_routes')->insert(['id' => $data['route'], 'tenant_id' => $tenant->id, 'name' => 'International lab',
            'dial_pattern' => '^(2010[0-9]{8})$', 'trunk_prefix' => '+', 'trunk_id' => $data['gateway'], 'enabled' => true]);
        $data['literal'] = (string) Str::uuid();
        DB::table('outbound_routes')->insert(['id' => $data['literal'], 'tenant_id' => $tenant->id, 'name' => 'Literal lab',
            'dial_pattern' => '\\+12025550123', 'trunk_id' => $data['gateway'], 'enabled' => true]);
        return $data;
    });
    ob_start();
    imagejpeg(imagecreatetruecolor(16, 16));
    $fixture['photo'] = base64_encode(ob_get_clean());
    echo json_encode($fixture, JSON_THROW_ON_ERROR);
    exit;
}
// The source already has phone_messages. In the disposable guest simulate a missing
// migration record and restore the original record after the failed switch.
if (in_array($argv[1] ?? '', ['conflict', 'clear-conflict'], true) && gethostname() === 'cx-isolated') {
    $name = '2026_12_13_060000_create_phone_messages';
    $pair = [$name, 'synthetic_panel_conflict'];
    [$from, $to] = $argv[1] === 'conflict' ? $pair : array_reverse($pair);
    if (DB::table('migrations')->where('migration', $from)->update(['migration' => $to]) !== 1) {
        throw new RuntimeException('Expected one disposable migration record.');
    }
}
if (($argv[1] ?? '') === 'seed') {
    // Exercise the old release controller against a synthetic cached GitHub index.
    Illuminate\Support\Facades\Cache::put('cx-release-index-v1', [[
        'tag_name' => 'engineering-lab', 'published_at' => '2026-12-12T18:00:00Z',
        'draft' => false, 'prerelease' => true,
        'assets' => array_map(fn ($name) => ['name' => $name],
            ['release.tar.gz', 'release.manifest', 'release.sig', 'native-app-v1']),
    ]], 120);
    DB::transaction(function () {
        $tenant = (string) Str::uuid();
        $trunk = (string) Str::uuid();
        DB::table('tenants')->insert(['id' => $tenant, 'name' => 'Lab', 'slug' => 'panel-lab']);
        foreach (['109', '110'] as $number) {
            DB::table('extensions')->insert(['id' => Str::uuid(), 'tenant_id' => $tenant, 'number' => $number,
                'sip_password' => password_hash(Str::random(32), PASSWORD_BCRYPT), 'enabled' => false]);
        }
        DB::table('trunks')->insert(['id' => $trunk, 'tenant_id' => $tenant, 'name' => 'Offline',
            'sip_host' => 'gateway.invalid', 'transport' => 'tls', 'enabled' => false, 'register' => false,
            'password' => Crypt::encryptString(Str::random(30))]);
        DB::table('outbound_routes')->insert(['id' => Str::uuid(), 'tenant_id' => $tenant,
            'name' => 'Lab route', 'dial_pattern' => '^999$', 'trunk_id' => $trunk, 'enabled' => false]);
        DB::table('sip_profiles')->insert(['id' => Str::uuid(), 'tenant_id' => $tenant, 'name' => 'Lab',
            'nat_enabled' => true, 'ext_rtp_ip' => '192.0.2.12', 'tls_enabled' => true, 'enabled' => false]);
        DB::table('call_records')->insert(['id' => Str::uuid(), 'tenant_id' => $tenant, 'uuid' => Str::uuid(),
            'direction' => 'internal', 'caller_id_number' => '109', 'destination_number' => '110',
            'started_at' => now(), 'ended_at' => now(), 'billable' => false, 'rated' => true]);
        DB::table('pbx_fax_inboxes')->insert(['id' => Str::uuid(), 'tenant_id' => $tenant, 'name' => 'Lab fax', 'enabled' => false]);
        App\Services\Mail\ManagedSmtp::store(['host' => 'smtp.invalid', 'port' => '465', 'encryption' => 'smtps',
            'username' => 'lab', 'smtp_password' => Str::random(32), 'from_address' => 'lab@example.invalid', 'from_name' => 'Lab']);
    });
}
if (($argv[1] ?? '') === 'check') {
    $schema = DB::getSchemaBuilder();
    if (!$schema->hasColumns('recording_holds', ['tenant_id', 'record_id', 'held_by'])
        || !$schema->hasColumns('recording_access_events', ['actor_id', 'action', 'occurred_at'])
        || !$schema->hasColumns('phone_messages', ['sender_scope', 'recipient_scope', 'photo', 'nonce'])
        || !$schema->hasColumn('sms_messages', 'sender_id')
        || config('nexvary.phone_tenant') || config('nexvary.verify_email')) {
        throw new RuntimeException('Unexpected mobile schema or implicit activation.');
    }
}
$rows = [];
foreach (['tenants', 'extensions', 'trunks', 'sip_profiles', 'outbound_routes', 'call_records', 'pbx_fax_inboxes'] as $table) {
    $rows[$table] = DB::table($table)->orderBy('id')->get();
}
$rows['auth'] = DB::table('users')->orderBy('id')->get(['id', 'password', 'mfa_enabled', 'mfa_secret']);
$rows['mail'] = DB::table('organization_settings')->where('key', 'platform.smtp.encrypted.v1')->value('value');
echo hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
