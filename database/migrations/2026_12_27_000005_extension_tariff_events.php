<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extension_tariff_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('billing_account_id');
            $table->uuid('extension_id');
            $table->uuid('rate_table_id')->nullable();
            $table->timestamp('effective_at');
            $table->unique(['tenant_id', 'billing_account_id', 'extension_id', 'effective_at'], 'extension_tariff_timeline');
        });
    }

    public function down(): void
    {
        if (DB::table('extension_tariff_events')->exists()) {
            throw new RuntimeException('Preserve extension tariff history before rollback.');
        }
        Schema::drop('extension_tariff_events');
    }
};
