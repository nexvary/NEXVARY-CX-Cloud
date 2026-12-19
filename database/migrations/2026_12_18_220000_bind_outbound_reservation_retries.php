<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_call_reservations', function (Blueprint $table) {
            // Legacy holds settle normally. Never infer a privacy grant for a retry.
            $table->char('admission_binding', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('outbound_call_reservations', function (Blueprint $table) {
            $table->dropColumn('admission_binding');
        });
    }
};
