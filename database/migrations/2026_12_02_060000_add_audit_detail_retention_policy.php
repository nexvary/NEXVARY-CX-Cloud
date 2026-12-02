<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('audit_details_hold')->default(true);
            $table->unsignedSmallInteger('audit_details_days')->default(365);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->timestamp('details_pruned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropColumn('details_pruned_at'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['audit_details_hold', 'audit_details_days']));
    }
};
