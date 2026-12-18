<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_records', fn (Blueprint $table) => $table->timestampTz('recording_sealed_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('call_records', fn (Blueprint $table) => $table->dropColumn('recording_sealed_at'));
    }
};
