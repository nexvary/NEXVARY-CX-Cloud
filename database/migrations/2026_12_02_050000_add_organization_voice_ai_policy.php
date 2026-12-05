<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_ai_policies', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('opted_in');
            $table->unsignedInteger('monthly_limit_cents');
            $table->unsignedSmallInteger('retention_days');
        });

        Schema::table('ai_sessions', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->index(['tenant_id', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_sessions', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'finished_at']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn('finished_at');
        });

        Schema::dropIfExists('voice_ai_policies');
    }
};
