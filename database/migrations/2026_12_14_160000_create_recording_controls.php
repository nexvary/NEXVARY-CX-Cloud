<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recording_holds', function (Blueprint $table) {
            $table->uuid('record_id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('held_by');
            $table->timestamp('held_at');
        });
        Schema::create('recording_access_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('tenant_id');
            $table->uuid('record_id');
            $table->uuid('actor_id');
            $table->string('action', 16);
            $table->timestamp('occurred_at');
            $table->index(['tenant_id', 'record_id', 'occurred_at'], 'recording_events_lookup');
        });
    }

    public function down(): void
    {
        if (DB::table('recording_holds')->exists() || DB::table('recording_access_events')->exists()) {
            throw new RuntimeException('Preserve recording holds and audit history before reverting.');
        }
        Schema::dropIfExists('recording_access_events');
        Schema::dropIfExists('recording_holds');
    }
};
