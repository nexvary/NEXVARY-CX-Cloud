<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_mail_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('invoice_id')->constrained()->restrictOnDelete();
            $table->uuid('recipient_id');
            $table->uuid('requested_by');
            $table->uuid('resend_of')->nullable()->unique();
            $table->unsignedInteger('edition');
            $table->char('fingerprint', 64);
            $table->string('state', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('created_at');
            $table->timestamp('updated_at');
            $table->unique(['invoice_id', 'recipient_id', 'edition'], 'invoice_mail_edition');
        });
    }

    public function down(): void
    {
        DB::statement('LOCK TABLE invoice_mail_outbox IN ACCESS EXCLUSIVE MODE');
        if (DB::table('invoice_mail_outbox')->exists()) {
            throw new RuntimeException('Preserve invoice delivery receipts before rollback.');
        }
        Schema::drop('invoice_mail_outbox');
    }
};
