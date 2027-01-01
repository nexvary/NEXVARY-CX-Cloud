<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('user_id');
            $table->unsignedBigInteger('token_id');
            $table->string('topic', 16);
            $table->boolean('enabled');
            $table->timestamps();
            $table->unique(['token_id', 'topic']);
            $table->index(['tenant_id', 'topic', 'enabled']);
        });
        Schema::create('device_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('subscription_id')->constrained('device_subscriptions');
            $table->char('event_id', 64);
            $table->string('kind', 32);
            $table->string('state', 16);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamps();
            $table->unique(['subscription_id', 'event_id']);
            $table->index(['subscription_id', 'state', 'available_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('device_subscriptions')->exists()) {
            throw new RuntimeException('Preserve device delivery history before rollback.');
        }
        Schema::drop('device_outbox');
        Schema::drop('device_subscriptions');
    }
};
