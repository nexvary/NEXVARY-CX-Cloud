<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_queues', function (Blueprint $t) {
            $t->integer('max_waiters')->default(0);
            $t->integer('no_agent_seconds')->default(0);
            $t->string('welcome_sound')->nullable();
            $t->string('announcement_sound')->nullable();
            $t->string('position_sound')->nullable();
        });
        Schema::table('call_records', function (Blueprint $t) {
            $t->uuid('queue_id')->nullable();
            $t->integer('queue_wait')->nullable();
            $t->string('queue_result', 24)->nullable();
            $t->index(['tenant_id', 'queue_id', 'ended_at']);
        });
        Schema::create('queue_callbacks', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('tenant_id');
            $t->uuid('queue_id');
            $t->string('destination', 20);
            $t->timestampTz('due_at');
            $t->timestampTz('completed_at')->nullable();
            $t->unique(['queue_id', 'destination', 'due_at']);
            $t->foreign(['queue_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('call_queues')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_callbacks');
        Schema::table('call_records', function (Blueprint $t) {
            $t->dropIndex(['tenant_id', 'queue_id', 'ended_at']);
            $t->dropColumn(['queue_id', 'queue_wait', 'queue_result']);
        });
        Schema::table('call_queues', fn (Blueprint $t) => $t->dropColumn([
            'max_waiters', 'no_agent_seconds', 'welcome_sound', 'announcement_sound', 'position_sound',
        ]));
    }
};
