<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extensions', function (Blueprint $table) {
            $table->text('mailbox_secret')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('extensions')->whereNotNull('mailbox_secret')->exists()) {
            throw new RuntimeException('Restore the paired database and application key before downgrade.');
        }
        Schema::table('extensions', fn (Blueprint $table) => $table->dropColumn('mailbox_secret'));
    }
};
