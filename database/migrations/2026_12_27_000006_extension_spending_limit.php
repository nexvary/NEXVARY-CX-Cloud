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
            $table->decimal('daily_spending_limit', 15, 6)->nullable();
            $table->string('limit_currency', 3)->nullable();
            $table->uuid('limit_account_id')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('extensions')->whereNotNull('daily_spending_limit')->exists()) {
            throw new RuntimeException('Preserve line limits before rollback.');
        }
        Schema::table('extensions', function (Blueprint $table) {
            $table->dropColumn(['daily_spending_limit', 'limit_currency', 'limit_account_id']);
        });
    }
};
