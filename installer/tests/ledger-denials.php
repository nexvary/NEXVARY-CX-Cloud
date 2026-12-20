<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_DATABASE') !== 'nexvary_cx_clean_role_lab' || ! getenv('CX_ROLE_LAB')) {
    exit(64);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = getenv('DB_DATABASE');
$identity = DB::selectOne('SELECT current_database() AS db, current_user AS role,
    inet_server_addr() AS host, inet_server_port() AS port, current_setting(\'cx.lab\',true) AS marker');
if ($identity->db !== $db || $identity->role !== $db || $identity->host !== '127.0.0.1'
    || $identity->port !== (int) getenv('DB_PORT') || $identity->marker !== getenv('CX_ROLE_LAB')) {
    exit(65);
}
$state = fn () => DB::selectOne("SELECT (SELECT json_agg(l ORDER BY sequence) FROM billing_ledger_entries l) AS rows,
    t.tgenabled, c.relowner, p.proowner, p.prosrc FROM pg_trigger t JOIN pg_proc p ON p.oid=t.tgfoid
    JOIN pg_class c ON c.oid=t.tgrelid WHERE t.tgname='protect_billing_ledger' AND c.oid='billing_ledger_entries'::regclass");
$before = $state();
if (! $before?->rows || $before->tgenabled !== 'A') {
    exit(66);
}
foreach (['SQL', 'Laravel'] as $api) {
    foreach ([
        'UPDATE billing_ledger_entries SET amount=0', 'DELETE FROM billing_ledger_entries',
        'TRUNCATE billing_ledger_entries CASCADE',
        'ALTER TABLE billing_ledger_entries DISABLE TRIGGER protect_billing_ledger',
        'DROP TRIGGER protect_billing_ledger ON billing_ledger_entries',
        'ALTER FUNCTION reject_billing_ledger_change() RENAME TO removed_guard',
        'CREATE OR REPLACE FUNCTION reject_billing_ledger_change() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RETURN NULL; END $$',
        "ALTER TABLE billing_ledger_entries OWNER TO $db",
        "SET ROLE {$db}_owner", "SET ROLE {$db}_migrate", 'SET ROLE postgres',
        'CREATE TABLE public.unapproved(id integer)',
    ] as $statement) {
        DB::beginTransaction();
        try {
            $api === 'SQL' ? DB::connection()->getPdo()->exec($statement) : DB::unprepared($statement);
            throw new RuntimeException('Unexpected success '.$statement);
        } catch (PDOException $e) {
            if (($e->errorInfo[0] ?? '') !== '42501' || str_contains($e->getMessage(), 'ledger is append-only')) {
                throw $e;
            }
        } finally {
            DB::rollBack();
        }
        if ($state() != $before) {
            throw new RuntimeException('Ledger or guard changed');
        }
    }
    echo "$api 12 privilege failures, state unchanged\n";
}
