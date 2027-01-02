<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_financial_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('billing_account_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('root_call_record_id')->constrained('call_records')->cascadeOnDelete();
            $table->foreignUuid('call_record_id')->constrained('call_records')->cascadeOnDelete();
            $table->string('root_call_uuid');
            $table->string('call_uuid');
            $table->string('record_type', 8); // leg or path
            $table->foreignUuid('gateway_id')->nullable()->constrained('trunks')->nullOnDelete();
            $table->unsignedInteger('supplier_seconds')->nullable();
            $table->unsignedInteger('customer_seconds')->default(0);
            $table->decimal('wholesale', 15, 6)->nullable();
            $table->decimal('retail', 15, 6);
            $table->decimal('gross', 15, 6)->nullable();
            $table->string('currency', 3);
            $table->string('supplier_status', 24);
            $table->char('tariff_hash', 64)->nullable();
            $table->char('source_hash', 64);
            $table->timestampTz('created_at');
            $table->unique(['tenant_id', 'billing_account_id', 'root_call_uuid', 'record_type', 'call_uuid'],
                'call_financial_reconciliation_once');
            $table->index(['tenant_id', 'billing_account_id', 'root_call_uuid'], 'call_financial_reconciliation_path');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_financial_reconciliations');
    }
};
