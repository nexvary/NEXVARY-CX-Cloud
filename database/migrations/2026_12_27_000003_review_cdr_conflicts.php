<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Preserve the first report and allow independent subsequent discrepancies.
        Schema::table('cdr_settlement_conflicts', function (Blueprint $table) {
            $table->dropPrimary();
            $table->primary(['tenant_id', 'call_record_id', 'reported_seconds', 'reported_end']);
        });
        Schema::create('cdr_settlement_reviews', function (Blueprint $table) {
            $table->uuid('tenant_id');
            $table->uuid('call_record_id');
            $table->integer('reported_seconds');
            $table->timestamp('reported_end');
            $table->integer('accepted_seconds');
            $table->timestamp('accepted_end');
            $table->uuid('debit_id');
            $table->string('ticket', 64);
            $table->string('operator', 100);
            $table->timestamp('reviewed_at');
            $identity = ['tenant_id', 'call_record_id', 'reported_seconds', 'reported_end'];
            $table->primary($identity);
            $table->foreign($identity, 'reviewed_conflict')->references($identity)->on('cdr_settlement_conflicts');
        });
    }

    public function down(): void
    {
        if (DB::table('cdr_settlement_reviews')->exists() || DB::table('cdr_settlement_conflicts')
            ->groupBy('tenant_id', 'call_record_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Preserve CDR review evidence before rollback.');
        }
        Schema::drop('cdr_settlement_reviews');
        Schema::table('cdr_settlement_conflicts', function (Blueprint $table) {
            $table->dropPrimary();
            $table->primary(['tenant_id', 'call_record_id']);
        });
    }
};
