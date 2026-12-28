<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_retail_windows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('billing_account_id');
            $table->uuid('source_table_id');
            $table->uuid('trunk_id');
            $table->uuid('rate_table_id');
            $table->boolean('fit_balance');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'billing_account_id', 'source_table_id', 'trunk_id', 'starts_at'], 'gateway_retail_start');
        });
    }

    public function down(): void
    {
        if (DB::table('gateway_retail_windows')->exists()) {
            throw new RuntimeException('Preserve gateway retail history before rollback.');
        }
        Schema::drop('gateway_retail_windows');
    }
};
