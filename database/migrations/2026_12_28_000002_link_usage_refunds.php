<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_ledger_entries', function (Blueprint $table) {
            $table->foreignUuid('refund_of')->nullable()->index()->constrained('billing_ledger_entries');
        });
        DB::statement("ALTER TABLE billing_ledger_entries ADD CONSTRAINT usage_refund_shape CHECK
            (refund_of IS NULL OR (kind = 'adjustment' AND amount > 0 AND operation_id IS NOT NULL
            AND recorded_by IS NOT NULL AND reason IS NOT NULL AND refund_of <> id))");
    }

    public function down(): void
    {
        DB::statement('LOCK TABLE billing_ledger_entries IN ACCESS EXCLUSIVE MODE');
        if (DB::table('billing_ledger_entries')->whereNotNull('refund_of')->exists()) {
            throw new RuntimeException('Preserve usage refund links before rollback.');
        }
        Schema::table('billing_ledger_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('refund_of'));
    }
};
