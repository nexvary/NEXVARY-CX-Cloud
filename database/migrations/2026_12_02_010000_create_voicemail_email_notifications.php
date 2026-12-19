<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voicemail_email_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('extension_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_fingerprint', 64);
            $table->timestamp('enabled_at');
        });

        Schema::create('voicemail_email_deliveries', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('extension_id')->constrained()->cascadeOnDelete();
            $table->uuid('message_id');
            $table->string('state', 12);
            $table->timestamp('attempted_at')->index();
            $table->primary(['user_id', 'extension_id', 'message_id'], 'voicemail_email_delivery_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voicemail_email_deliveries');
        Schema::dropIfExists('voicemail_email_preferences');
    }
};
