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
    // Keep the signed source's migration ledger intact. A disposable view collides
    // with the new CREATE TABLE and cannot be mistaken for the real billing table.
    if ($argv[1] === 'conflict') {
        DB::statement('CREATE VIEW billing_rate_versions AS SELECT 1 AS cx_lab_collision');
    } else {
        if (!DB::getSchemaBuilder()->hasColumn('pbx_fax_jobs', 'source_sha256')
            || DB::table('migrations')->where('migration', '2026_12_15_050000_schedule_billing_rate_versions')->exists()
            || DB::table('billing_rate_versions')->value('cx_lab_collision') != 1) {
            throw new RuntimeException('Expected the fax migration and an uncommitted billing migration.');
        }
        DB::statement('DROP VIEW billing_rate_versions');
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
        $rate = (string) Str::uuid();
        $account = (string) Str::uuid();
        DB::table('rate_tables')->insert(['id' => $rate, 'name' => 'Lab tariff', 'currency' => 'USD']);
        DB::table('rates')->insert(['id' => Str::uuid(), 'rate_table_id' => $rate, 'prefix' => '1202',
            'rate_per_minute' => '0.012345', 'connection_fee' => '0.004321']);
        DB::table('billing_accounts')->insert(['id' => $account, 'tenant_id' => $tenant, 'name' => 'Lab balance',
            'type' => 'prepaid', 'balance' => '14.123456', 'currency' => 'USD', 'rate_table_id' => $rate]);
        DB::table('invoices')->insert(['id' => Str::uuid(), 'billing_account_id' => $account,
            'invoice_number' => 'LAB-11', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
            'subtotal' => '1.23', 'total' => '1.23', 'currency' => 'USD']);
        DB::table('call_queues')->insert(['id' => Str::uuid(), 'tenant_id' => $tenant,
            'name' => 'Lab queue', 'extension' => '7821', 'enabled' => false]);
        // Keep no usable plaintext. A row comparison is distinct from an on-device sign-in.
        DB::table('personal_access_tokens')->insert(['tokenable_type' => App\Models\User::class,
            'tokenable_id' => DB::table('users')->orderBy('id')->value('id'),
            'name' => 'device-lab-upgrade', 'token' => hash('sha256', random_bytes(32)),
            'abilities' => json_encode(['mobile']), 'expires_at' => now()->addDay(), 'created_at' => now()]);
        App\Services\Mail\ManagedSmtp::store(['host' => 'smtp.invalid', 'port' => '465', 'encryption' => 'smtps',
            'username' => 'lab', 'smtp_password' => Str::random(32), 'from_address' => 'lab@example.invalid', 'from_name' => 'Lab']);
    });
}
if (($argv[1] ?? '') === 'check') {
    $schema = DB::getSchemaBuilder();
    if (!$schema->hasColumn('pbx_fax_jobs', 'source_sha256')
        || !$schema->hasColumns('queue_callbacks', ['queue_id', 'tenant_id', 'due_at', 'completed_at'])
        || !$schema->hasColumns('call_records', ['queue_id', 'queue_wait', 'queue_result', 'recording_sealed_at'])
        || (int) DB::table('call_queues')->where('extension', '7821')->sole()->max_waiters !== 0
        || !$schema->hasColumn('billing_accounts', 'monthly_limit')
        || !$schema->hasColumn('billing_ledger_entries', 'reverses_id')
        || DB::table('billing_ledger_entries')->whereNotNull('reverses_id')->exists()
        || !$schema->hasColumns('billing_rate_versions', ['rate_id', 'effective_from', 'billing_increment'])
        || !$schema->hasColumns('call_charges', ['rate_version_id', 'billing_increment', 'minimum_duration'])
        || !$schema->hasColumn('call_queues', 'wrap_up_seconds')
        || (int) DB::table('call_queues')->where('extension', '7821')->sole()->wrap_up_seconds !== 5
        || !$schema->hasColumns('recording_holds', ['tenant_id', 'record_id', 'held_by'])
        || !$schema->hasColumns('recording_access_events', ['actor_id', 'action', 'occurred_at'])
        || !$schema->hasColumns('phone_messages', ['sender_scope', 'recipient_scope', 'photo', 'nonce'])
        || !$schema->hasColumn('sms_messages', 'sender_id')
        || config('nexvary.phone_tenant') || config('nexvary.verify_email')) {
        throw new RuntimeException('Unexpected mobile schema or implicit activation.');
    }
}
$rows = [];
foreach (['tenants', 'extensions', 'trunks', 'sip_profiles', 'outbound_routes', 'call_records', 'pbx_fax_inboxes',
    'billing_accounts', 'invoices', 'rate_tables', 'rates'] as $table) {
    $rows[$table] = DB::table($table)->orderBy('id')->get();
    if ($table === 'billing_accounts') {
        foreach ($rows[$table] as $row) {
            // Legacy accounts had no monthly cap. Verify that invariant before
            // comparing the complete pre-upgrade row including the balance.
            if (isset($row->monthly_limit)) throw new RuntimeException('Unexpected monthly cap on a legacy account.');
            unset($row->monthly_limit);
        }
    }
    if ($table === 'extensions') {
        foreach ($rows[$table] as $row) {
            if (!empty($row->vm_fallback) || isset($row->vm_prompt_id) || isset($row->vm_retention_days) || isset($row->vm_max_messages)) throw new RuntimeException('Unexpected voicemail change.');
            unset($row->vm_fallback, $row->vm_prompt_id, $row->vm_retention_days, $row->vm_max_messages);
        }
    }
    if ($table === 'call_records') {
        foreach ($rows[$table] as $row) {
            foreach (['phone_origin', 'phone_recipient', 'phone_private', 'queue_id', 'queue_wait', 'queue_result', 'queue_agent_id', 'queue_talk', 'recording_sealed_at'] as $field) {
                if (isset($row->$field)) throw new RuntimeException('Unexpected legacy CDR disclosure.');
                unset($row->$field);
            }
        }
    }
}
$rows['device'] = DB::table('personal_access_tokens')->where('name', 'device-lab-upgrade')->sole();
$rows['queue'] = DB::table('call_queues')->where('extension', '7821')->sole(['id', 'tenant_id', 'name', 'extension', 'enabled']);
foreach (['recording', 'voicemail'] as $kind) {
    $path = storage_path('app/'.$kind.'-lab.wav');
    if (($argv[1] ?? '') === 'seed') {
        $sound = random_bytes(16000);
        $wav = 'RIFF'.pack('V', 16036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', 16000).$sound;
        if (file_put_contents($path, $wav) !== strlen($wav)) {
            throw new RuntimeException('Could not stage synthetic media.');
        }
    }
    if (!is_file($path) || filesize($path) !== 16044 || !is_readable($path)) {
        throw new RuntimeException('Missing synthetic media.');
    }
    $rows[$kind] = hash_file('sha256', $path);
}
$rows['auth'] = DB::table('users')->orderBy('id')->get(['id', 'password', 'mfa_enabled', 'mfa_secret']);
$rows['mail'] = DB::table('organization_settings')->where('key', 'platform.smtp.encrypted.v1')->value('value');
echo hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
