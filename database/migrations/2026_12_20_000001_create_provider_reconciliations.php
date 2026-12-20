<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->uuid('tenant_id');
            $table->uuid('billing_account_id');
            $table->string('currency', 3);
            $table->date('statement_day');
            $table->unsignedInteger('revision');
            $table->char('statement_hash', 64);
            $table->char('tariff_hash', 64);
            $table->char('calls_hash', 64);
            $table->boolean('complete');
            $table->jsonb('disputes');
            $table->jsonb('summary');
            $table->jsonb('details');
            $table->timestampTz('created_at');
            $table->unique(['tenant_id', 'billing_account_id', 'currency', 'statement_day', 'revision'], 'provider_day_revision');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_reconciliations');
    }
};
