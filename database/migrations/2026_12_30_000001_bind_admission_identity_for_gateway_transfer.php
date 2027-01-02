<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_call_reservations', function (Blueprint $table): void {
            $table->char('admission_identity', 64)->nullable()->after('admission_binding');
        });
    }

    public function down(): void
    {
        Schema::table('outbound_call_reservations', function (Blueprint $table): void {
            $table->dropColumn('admission_identity');
        });
    }
};
