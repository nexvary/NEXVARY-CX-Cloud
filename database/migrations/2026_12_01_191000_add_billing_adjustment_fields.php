<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_ledger_entries', function (Blueprint $table): void {
            $table->uuid('operation_id')->nullable();
            $table->uuid('recorded_by')->nullable();
            $table->string('reason')->nullable();
            $table->unique(['billing_account_id', 'operation_id']);
        });
    }

    public function down(): void
    {
        Schema::table('billing_ledger_entries', function (Blueprint $table): void {
            $table->dropUnique(['billing_account_id', 'operation_id']);
            $table->dropColumn(['operation_id', 'recorded_by', 'reason']);
        });
    }
};
