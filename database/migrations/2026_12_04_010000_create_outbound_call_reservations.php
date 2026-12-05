<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_call_reservations', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('call_uuid');
            $table->uuid('extension_id');
            $table->uuid('billing_account_id')->nullable();
            $table->string('destination', 30);
            $table->decimal('reserved_amount', 18, 6)->default(0);
            $table->json('rate')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('hold_released_at')->nullable();
            $table->primary(['tenant_id', 'call_uuid']);
            $table->index(['tenant_id', 'ended_at']);
            $table->index(['billing_account_id', 'hold_released_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_call_reservations');
    }
};
