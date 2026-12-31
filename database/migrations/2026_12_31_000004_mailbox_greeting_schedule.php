<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extensions', fn (Blueprint $table) => $table->json('vm_schedule')->nullable());
    }

    public function down(): void
    {
        Schema::table('extensions', fn (Blueprint $table) => $table->dropColumn('vm_schedule'));
    }
};
