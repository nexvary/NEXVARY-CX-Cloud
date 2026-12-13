<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sender')->references('id')->on('extensions')->cascadeOnDelete();
            $table->foreignUuid('recipient')->references('id')->on('extensions')->cascadeOnDelete();
            $table->uuid('nonce');
            $table->text('body');
            $table->text('photo')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['tenant_id', 'sender', 'nonce']);
            $table->index(['tenant_id', 'recipient', 'sender', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_messages');
    }
};
