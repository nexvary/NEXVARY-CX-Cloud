<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ivr_menus', function (Blueprint $table) {
            $table->string('prompt_locale', 2)->default('en');
            $table->string('invalid_file')->nullable();
            $table->string('exit_file')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ivr_menus', function (Blueprint $table) {
            $table->dropColumn(['prompt_locale', 'invalid_file', 'exit_file']);
        });
    }
};
