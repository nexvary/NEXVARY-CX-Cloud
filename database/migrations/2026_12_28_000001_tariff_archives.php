<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tariff_archives', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // No cascade. A retired table must remain recoverable.
            $table->uuid('rate_table_id')->index();
            $table->uuid('actor_id');
            $table->string('currency', 3);
            $table->char('sha256', 64);
            $table->longText('source_csv');
            $table->timestamp('imported_at');
            $table->timestamp('first_enabled_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('tariff_archives')->exists()) {
            throw new RuntimeException('Preserve tariff archives before rollback.');
        }
        Schema::drop('tariff_archives');
    }
};
