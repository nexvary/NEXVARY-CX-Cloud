<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('invoice_id')->constrained()->restrictOnDelete();
            $table->uuid('actor_id');
            $table->string('reference', 64);
            $table->string('currency', 3);
            $table->decimal('amount', 20, 6);
            $table->uuid('refund_of')->nullable();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'reference']);
            $table->index(['invoice_id', 'tenant_id']);
        });
        Schema::table('invoice_receipts', function (Blueprint $table) {
            $table->foreign('refund_of')->references('id')->on('invoice_receipts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('invoice_receipts')->exists()) {
            throw new RuntimeException('Preserve invoice receipts before rollback.');
        }
        Schema::drop('invoice_receipts');
    }
};
