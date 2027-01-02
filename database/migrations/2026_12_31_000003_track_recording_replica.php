<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_records', function (Blueprint $table) {
            $table->char('sealed_replica_sha256', 64)->nullable();
            $table->timestampTz('replica_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('call_records', fn (Blueprint $table) => $table->dropColumn(['sealed_replica_sha256', 'replica_verified_at']));
    }
};
