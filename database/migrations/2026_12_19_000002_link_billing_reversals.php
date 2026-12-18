<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_ledger_entries', function (Blueprint $table) {
            $table->foreignUuid('reverses_id')->nullable()->unique()
                ->constrained('billing_ledger_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('billing_ledger_entries')->whereNotNull('reverses_id')->exists()) {
            throw new RuntimeException('Restore the ledger snapshot to preserve posted reversal links.');
        }
        Schema::table('billing_ledger_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reverses_id');
        });
    }
};
