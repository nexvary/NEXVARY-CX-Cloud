<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trunks', function (Blueprint $table) {
            $table->timestamp('last_connection_observed_at')->nullable();
        });
        Schema::table('call_records', function (Blueprint $table) {
            $table->unsignedBigInteger('caller_leg_media_packets')->nullable();
            $table->decimal('caller_leg_mos', 4, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('call_records', function (Blueprint $table) {
            $table->dropColumn(['caller_leg_media_packets', 'caller_leg_mos']);
        });
        Schema::table('trunks', function (Blueprint $table) {
            $table->dropColumn('last_connection_observed_at');
        });
    }
};
