<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_ledger_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('billing_account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('sequence');
            $table->string('kind', 24);
            $table->string('currency', 3);
            $table->decimal('amount', 15, 6);
            $table->decimal('balance_after', 15, 6);
            $table->uuid('call_charge_id')->nullable()->unique();
            $table->string('call_uuid')->nullable()->unique();
            $table->timestamp('created_at');
            $table->unique(['billing_account_id', 'sequence']);
            $table->index(['tenant_id', 'billing_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_ledger_entries');
    }
};
