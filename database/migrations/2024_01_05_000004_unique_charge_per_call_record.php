<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_charges', function (Blueprint $table) {
            $table->unique('call_record_id');
        });
    }

    public function down(): void
    {
        Schema::table('call_charges', function (Blueprint $table) {
            $table->dropUnique(['call_record_id']);
        });
    }
};
