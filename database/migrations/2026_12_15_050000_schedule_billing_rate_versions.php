<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_rate_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('rate_id')->constrained('rates')->restrictOnDelete();
            $table->string('currency', 3);
            $table->timestamp('effective_from');
            $table->timestamp('effective_until')->nullable();
            $table->smallInteger('iso_weekday')->nullable();
            $table->smallInteger('from_minute');
            $table->smallInteger('until_minute');
            $table->decimal('rate_per_minute', 12, 6);
            $table->decimal('connection_fee', 10, 6);
            $table->integer('billing_increment');
            $table->integer('minimum_duration');
            $table->timestamp('created_at');
            $table->index(['rate_id', 'effective_from']);
        });
        Schema::table('call_charges', function (Blueprint $table) {
            $table->uuid('rate_version_id')->nullable();
            $table->integer('billing_increment')->nullable();
            $table->integer('minimum_duration')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('call_charges', fn (Blueprint $table) =>
            $table->dropColumn(['rate_version_id', 'billing_increment', 'minimum_duration']));
        Schema::dropIfExists('billing_rate_versions');
    }
};
