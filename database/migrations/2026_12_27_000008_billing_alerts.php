<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_accounts', function (Blueprint $table) {
            $table->string('alert_currency', 3)->nullable();
            $table->decimal('low_threshold', 15, 6)->nullable();
            $table->decimal('hourly_threshold', 15, 6)->nullable();
        });
        Schema::create('billing_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('billing_account_id');
            $table->string('currency', 3);
            $table->string('kind', 16);
            $table->decimal('observed', 24, 6);
            $table->decimal('threshold', 15, 6);
            $table->timestamp('created_at');
            $table->timestamp('resolved_at')->nullable();
            $table->index(['billing_account_id', 'kind', 'created_at']);
        });
        DB::statement('CREATE UNIQUE INDEX billing_alert_open ON billing_alerts (billing_account_id, kind) WHERE resolved_at IS NULL');
    }

    public function down(): void
    {
        if (DB::table('billing_alerts')->exists() || DB::table('billing_accounts')->whereNotNull('alert_currency')->exists()) {
            throw new RuntimeException('Preserve billing alerts and configuration before rollback.');
        }
        Schema::drop('billing_alerts');
        Schema::table('billing_accounts', function (Blueprint $table) {
            $table->dropColumn(['alert_currency', 'low_threshold', 'hourly_threshold']);
        });
    }
};
