<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Keep all thirteen integer places and the original precision of existing drafts.
        DB::statement('ALTER TABLE invoices
            ADD COLUMN minor_units smallint NOT NULL DEFAULT 2 CHECK (minor_units IN (0,2,3,4)),
            ALTER COLUMN subtotal TYPE numeric(17,4),
            ALTER COLUMN tax TYPE numeric(17,4),
            ALTER COLUMN total TYPE numeric(17,4)');
    }

    public function down(): void
    {
        DB::statement('LOCK TABLE invoices IN ACCESS EXCLUSIVE MODE');
        if (DB::table('invoices')->where('minor_units', '<>', 2)
            ->orWhereRaw('subtotal <> round(subtotal,2) OR tax <> round(tax,2) OR total <> round(total,2)')->exists()) {
            throw new RuntimeException('Rollback would discard invoice precision.');
        }
        DB::statement('ALTER TABLE invoices DROP COLUMN minor_units,
            ALTER COLUMN subtotal TYPE numeric(15,2), ALTER COLUMN tax TYPE numeric(15,2),
            ALTER COLUMN total TYPE numeric(15,2)');
    }
};
