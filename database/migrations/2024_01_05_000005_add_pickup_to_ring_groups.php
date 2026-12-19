<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ring_groups', function (Blueprint $table): void {
            $table->boolean('pickup_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('ring_groups', function (Blueprint $table): void {
            $table->dropColumn('pickup_enabled');
        });
    }
};
