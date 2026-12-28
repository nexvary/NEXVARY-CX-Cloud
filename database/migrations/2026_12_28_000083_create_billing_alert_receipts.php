<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_alert_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('alert_id');
            $table->foreign('alert_id')->references('id')->on('billing_alerts')->restrictOnDelete();
            $table->uuid('tenant_id');
            $table->uuid('user_id');
            // Preserve the numeric installation reference after logout, never the bearer.
            $table->unsignedBigInteger('token_id');
            $table->unsignedSmallInteger('attempt');
            $table->string('state', 16);
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['alert_id', 'token_id', 'attempt'], 'billing_alert_attempt');
        });
    }

    public function down(): void
    {
        if (DB::table('billing_alert_receipts')->exists()) {
            throw new RuntimeException('Preserve alert delivery history before rollback.');
        }
        Schema::drop('billing_alert_receipts');
    }
};
