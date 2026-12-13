<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phone_messages', function (Blueprint $table) {
            // Do not guess the identity of participants for pre-existing records.
            $table->char('sender_scope', 64)->nullable();
            $table->char('recipient_scope', 64)->nullable();
            $table->index(['tenant_id', 'sender', 'recipient', 'id'], 'phone_outgoing_by_peer');
        });
    }

    public function down(): void
    {
        Schema::table('phone_messages', function (Blueprint $table) {
            $table->dropIndex('phone_outgoing_by_peer');
            $table->dropColumn(['sender_scope', 'recipient_scope']);
        });
    }
};
