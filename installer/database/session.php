<?php

// Run in a private migration job, or check the actual cached service connection.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$mode = $argv[1] ?? '';
$database = getenv('DB_DATABASE');
$host = getenv('DB_HOST');
$user = getenv('DB_USERNAME');
if (! in_array($mode, ['migrate', 'status', 'runtime'], true)
    || ! preg_match('/^nexvary_cx(_clean_[a-z0-9_]{1,30})?$/D', $database)
    || ! in_array($host, ['postgres', '127.0.0.1'], true)
    || $user !== $database.($host === 'postgres' ? '_web' : '')) {
    exit(64);
}

if ($mode !== 'runtime') {
    $user = $database.'_migrate';
    $secret = trim(stream_get_contents(STDIN));
    if (! preg_match('/^[a-f0-9]{64}$/D', $secret)) {
        exit(65);
    }
    foreach (['DB_USERNAME' => $user, 'DB_PASSWORD' => $secret, 'DB_URL' => '',
        'DB_CONNECTION' => 'pgsql', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
        'APP_CONFIG_CACHE' => '/tmp/cx-'.bin2hex(random_bytes(16)).'.php'] as $key => $value) {
        putenv("$key=$value");
        $_SERVER[$key] = $_ENV[$key] = $value;
    }
}
try {
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $config = config('database.connections.pgsql');
    if (config('database.default') !== 'pgsql' || $config['host'] !== $host || $config['database'] !== $database
        || $config['username'] !== $user || ! empty($config['url'])
        || (string) $config['port'] !== (getenv('DB_PORT') ?: '5432')) {
        exit(66);
    }
    $owner = $database.'_owner';
    $identity = DB::selectOne('SELECT session_user AS login, current_user AS effective, current_database() AS db,
        pg_get_userbyid(datdba) AS owner FROM pg_database WHERE datname=current_database()');
    if ($identity->login !== $user || $identity->effective !== ($mode === 'runtime' ? $user : $owner)
        || $identity->db !== $database || $identity->owner !== $owner) {
        exit(67);
    }
    if ($mode !== 'runtime') {
        if (! DB::selectOne('SELECT pg_try_advisory_lock(440017) AS acquired')->acquired) {
            exit(68);
        }
        if ($mode === 'migrate') {
            $paths = [];
            foreach (array_slice($argv, 2) as $arg) {
                if (! preg_match('~^--path=(database/migrations/[a-z0-9_]+\.php)$~D', $arg, $match)) {
                    exit(69);
                }
                $paths[] = $match[1];
            }
            if ($kernel->call('migrate', ['--force' => true, '--path' => $paths, '--no-interaction' => true]) !== 0) {
                exit(70);
            }
        }
        $pending = array_diff(array_keys(app('migrator')->getMigrationFiles(database_path('migrations'))),
            app('migrator')->getRepository()->getRan());
        exit($pending ? 71 : 0);
    }
    $guard = DB::selectOne(<<<'SQL'
        SELECT session_user AS login, current_user AS effective, pg_get_userbyid(d.datdba) AS database_owner,
            pg_get_userbyid(n.nspowner) AS schema_owner, pg_get_userbyid(c.relowner) AS table_owner,
            pg_get_userbyid(p.proowner) AS function_owner, t.tgenabled AS guard
        FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_proc p ON p.oid=t.tgfoid
        JOIN pg_namespace n ON n.oid=c.relnamespace JOIN pg_database d ON d.datname=current_database()
        JOIN pg_roles r ON r.rolname=current_user
        WHERE c.oid='public.billing_ledger_entries'::regclass AND p.oid='public.reject_billing_ledger_change()'::regprocedure
          AND t.tgname='protect_billing_ledger' AND t.tgenabled='A' AND t.tgtype=58
          AND encode(sha256(convert_to(trim(p.prosrc),'UTF8')),'hex')='58621b2b2b7cc75f6058c4d606dbb11f1511eff6df66f1e01aab551cc7ee03e0'
          AND NOT (r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls OR p.prosecdef)
          AND NOT EXISTS (SELECT FROM pg_auth_members WHERE member=r.oid)
          AND NOT EXISTS (SELECT FROM pg_roles WHERE rolname IN (current_database()||'_owner',current_database()||'_migrate') AND rolcanlogin)
          AND NOT has_schema_privilege(n.oid,'CREATE') AND NOT has_database_privilege(d.oid,'CREATE,TEMP')
          AND NOT has_any_column_privilege(c.oid,'UPDATE') AND NOT has_table_privilege(c.oid,'DELETE,TRUNCATE,TRIGGER')
          AND has_table_privilege(c.oid,'INSERT') AND has_table_privilege(c.oid,'SELECT')
        SQL);
    if (! $guard || [$guard->database_owner, $guard->schema_owner, $guard->table_owner, $guard->function_owner]
        !== array_fill(0, 4, $owner)) {
        exit(72);
    }
    echo json_encode($guard, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    // Laravel's console handler may render exceptions without a nonzero process status.
    fwrite(STDERR, 'Database role check or migration failed ('.get_class($error)."). Keep services stopped.\n");
    exit(73);
}
