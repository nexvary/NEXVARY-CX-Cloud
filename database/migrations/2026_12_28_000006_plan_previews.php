<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_preview_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('tenant_id');
            $table->uuid('account_id');
            $table->uuid('operation');
            $table->string('currency', 3);
            $table->string('timezone', 64);
            $table->string('action', 16);
            $table->string('state', 16);
            $table->string('plan', 64);
            $table->decimal('monthly', 15, 6);
            $table->bigInteger('epoch');
            $table->unique(['tenant_id', 'account_id', 'operation'], 'plan_preview_operation');
        });
        Schema::create('plan_preview_months', function (Blueprint $table) {
            $table->uuid('tenant_id');
            $table->uuid('account_id');
            $table->string('month', 7);
            $table->string('currency', 3);
            $table->string('timezone', 64);
            $table->integer('period_seconds');
            $table->integer('active_seconds');
            $table->decimal('amount', 15, 6);
            $table->timestamp('generated_at');
            $table->primary(['tenant_id', 'account_id', 'month'], 'plan_preview_month');
        });
        Schema::create('bundle_preview_grants', function (Blueprint $table) {
            $table->uuid('tenant_id');
            $table->uuid('account_id');
            $table->uuid('id');
            $table->string('prefix', 20);
            $table->integer('priority');
            $table->integer('total_seconds');
            $table->integer('available_seconds');
            $table->bigInteger('start_epoch');
            $table->bigInteger('end_epoch');
            $table->primary(['tenant_id', 'account_id', 'id'], 'bundle_preview_grant');
        });
        Schema::create('bundle_preview_calls', function (Blueprint $table) {
            $table->uuid('tenant_id');
            $table->uuid('account_id');
            $table->uuid('call_id');
            $table->char('binding', 64);
            $table->string('currency', 3);
            $table->timestamp('held_at');
            $table->timestamp('closed_at')->nullable();
            $table->integer('cap');
            $table->integer('held_seconds');
            $table->integer('answered_seconds')->nullable();
            $table->integer('used_seconds')->nullable();
            $table->decimal('overage', 15, 6)->nullable();
            $table->json('allocations');
            $table->json('rate');
            $table->primary(['tenant_id', 'account_id', 'call_id'], 'bundle_preview_call');
        });
    }

    public function down(): void
    {
        $tables = ['bundle_preview_calls', 'bundle_preview_grants', 'plan_preview_months', 'plan_preview_events'];
        foreach ($tables as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Preserve plan preview evidence before rollback.');
            }
        }
        foreach ($tables as $table) {
            Schema::drop($table);
        }
    }
};
