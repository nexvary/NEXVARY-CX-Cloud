<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_credit_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('refund_entry_id')->unique()->constrained('billing_ledger_entries')->restrictOnDelete();
            $table->uuid('approved_by');
            $table->string('currency', 3);
            $table->decimal('subtotal', 20, 6);
            $table->decimal('tax', 20, 6);
            $table->decimal('total', 20, 6);
            $table->timestamp('created_at');
            $table->index(['invoice_id', 'tenant_id']);
        });
        DB::statement('ALTER TABLE invoice_credit_notes ADD CONSTRAINT valid_credit_note CHECK
            (subtotal >= 0 AND tax >= 0 AND total = subtotal + tax)');
    }

    public function down(): void
    {
        DB::statement('LOCK TABLE invoice_credit_notes IN ACCESS EXCLUSIVE MODE');
        if (DB::table('invoice_credit_notes')->exists()) {
            throw new RuntimeException('Preserve credit notes before rollback.');
        }
        Schema::drop('invoice_credit_notes');
    }
};
