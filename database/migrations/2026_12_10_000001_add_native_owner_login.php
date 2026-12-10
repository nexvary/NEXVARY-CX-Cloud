<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->boolean('uses_native_owner_login')->default(false);
        });
    }

    public function down(): void
    {
        // Existing native owners have no mailbox. Preserve their nullable email
        // when reversing only the login feature.
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('uses_native_owner_login');
        });
    }
};
