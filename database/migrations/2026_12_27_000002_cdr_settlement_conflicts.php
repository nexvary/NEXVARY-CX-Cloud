<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cdr_settlement_conflicts', function (Blueprint $table) {
            $table->uuid('tenant_id');
            $table->uuid('call_record_id');
            $table->integer('reported_seconds');
            $table->timestamp('reported_end');
            $table->timestamp('detected_at');
            $table->primary(['tenant_id', 'call_record_id']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('cdr_settlement_conflicts')->exists()) {
            throw new RuntimeException('Preserve unresolved CDR conflicts before rollback.');
        }
        Schema::dropIfExists('cdr_settlement_conflicts');
    }
};
