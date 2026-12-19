<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->uuid('dispatch_id')->nullable();
            $table->uuid('dispatch_claim')->nullable();
            $table->string('dispatch_provider', 64)->nullable();
            $table->unsignedTinyInteger('dispatch_attempts')->default(0);
            $table->timestamp('dispatch_due_at')->nullable();
            $table->unique(['sent_by', 'dispatch_id']);
            $table->index(['status', 'dispatch_due_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->dropUnique(['sent_by', 'dispatch_id']);
            $table->dropIndex(['status', 'dispatch_due_at']);
            $table->dropColumn(['dispatch_id', 'dispatch_claim', 'dispatch_provider', 'dispatch_attempts', 'dispatch_due_at']);
        });
    }
};
