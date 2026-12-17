<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_queues', function (Blueprint $table) {
            $table->string('overflow_type', 16)->default('extension');
            $table->uuid('overflow_id')->nullable();
            $table->integer('estimate_seconds')->default(0);
            $table->uuid('estimate_prompt')->nullable();
            $table->uuid('record_notice')->nullable();
            $table->integer('sla_seconds')->default(20);
        });
        Schema::table('call_records', function (Blueprint $table) {
            $table->integer('queue_talk')->nullable();
            $table->uuid('queue_agent_id')->nullable();
        });
        Schema::table('queue_callbacks', function (Blueprint $table) {
            $table->uuid('claimed_by')->nullable();
            $table->timestampTz('claimed_until')->nullable();
        });
        Schema::table('extensions', function (Blueprint $table) {
            $table->uuid('vm_prompt_id')->nullable();
            $table->integer('vm_retention_days')->nullable();
            $table->integer('vm_max_messages')->nullable();
            $table->boolean('vm_fallback')->default(false);
        });
        Schema::create('fax_attempts', function (Blueprint $table) {
            $table->uuid('call_uuid')->primary();
            $table->uuid('tenant_id');
            $table->foreignUuid('job_id')->constrained('pbx_fax_jobs')->cascadeOnDelete();
            $table->string('state', 24);
            $table->integer('pages')->nullable();
            $table->integer('result_code')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->index(['tenant_id', 'job_id']);
        });
        Schema::create('fax_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->foreignUuid('actor_id')->constrained('users')->cascadeOnDelete();
            $table->longText('document');
            $table->timestampTz('created_at');
            $table->index(['tenant_id', 'actor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fax_drafts');
        Schema::dropIfExists('fax_attempts');
        Schema::table('extensions', fn (Blueprint $t) => $t->dropColumn(['vm_prompt_id', 'vm_retention_days', 'vm_max_messages', 'vm_fallback']));
        Schema::table('queue_callbacks', fn (Blueprint $t) => $t->dropColumn(['claimed_by', 'claimed_until']));
        Schema::table('call_records', fn (Blueprint $t) => $t->dropColumn(['queue_talk', 'queue_agent_id']));
        Schema::table('call_queues', fn (Blueprint $t) => $t->dropColumn([
            'overflow_type', 'overflow_id', 'estimate_seconds', 'estimate_prompt', 'record_notice', 'sla_seconds',
        ]));
    }
};
