<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recording_deletions', function (Blueprint $table) {
            // Keep the audit record when the ordinary call detail record expires.
            $table->uuid('record_id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('requested_by')->nullable();
            $table->string('reason', 16);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('requested_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('last_failed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recording_deletions');
    }
};
