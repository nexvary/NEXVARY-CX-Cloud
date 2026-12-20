<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_billing_ledger_change() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Billing ledger is append-only' USING ERRCODE = '42501';
            END
            $$;
            CREATE TRIGGER protect_billing_ledger
                BEFORE UPDATE OR DELETE OR TRUNCATE ON billing_ledger_entries
                FOR EACH STATEMENT EXECUTE FUNCTION reject_billing_ledger_change();
            ALTER TABLE billing_ledger_entries ENABLE ALWAYS TRIGGER protect_billing_ledger;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER protect_billing_ledger ON billing_ledger_entries;
            DROP FUNCTION reject_billing_ledger_change()');
    }
};
