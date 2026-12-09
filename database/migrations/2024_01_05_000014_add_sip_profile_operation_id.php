<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sip_profiles', function (Blueprint $table) {
            $table->uuid('pbx_operation_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sip_profiles', function (Blueprint $table) {
            $table->dropColumn('pbx_operation_id');
        });
    }
};
