<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fraud_alert_deliveries', function (Blueprint $table) {
            $table->uuid('event_id')->primary();
            $table->foreign('event_id')->references('id')->on('audit_logs')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('sent_at')->nullable();
            $table->index(['sent_at', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_alert_deliveries');
    }
};
