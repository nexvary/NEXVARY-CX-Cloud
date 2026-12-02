<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fax_email_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('inbox_id')->constrained('pbx_fax_inboxes')->cascadeOnDelete();
            $table->string('recipient_fingerprint', 64);
            $table->timestamp('enabled_at');
            $table->unique(['user_id', 'inbox_id']);
        });

        Schema::create('fax_email_deliveries', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('receipt_id')->constrained('pbx_fax_receipts')->cascadeOnDelete();
            $table->string('state', 12);
            $table->timestamp('attempted_at')->index();
            $table->primary(['user_id', 'receipt_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fax_email_deliveries');
        Schema::dropIfExists('fax_email_preferences');
    }
};
