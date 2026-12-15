<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_records', function (Blueprint $table) {
            $table->char('phone_origin', 64)->nullable();
            $table->char('phone_recipient', 64)->nullable();
            $table->boolean('phone_private')->nullable();
            $table->index(['tenant_id', 'phone_origin', 'started_at'], 'cdr_phone_origin');
            $table->index(['tenant_id', 'phone_recipient', 'started_at'], 'cdr_phone_recipient');
        });
    }

    public function down(): void
    {
        Schema::table('call_records', function (Blueprint $table) {
            $table->dropIndex('cdr_phone_origin');
            $table->dropIndex('cdr_phone_recipient');
            $table->dropColumn(['phone_origin', 'phone_recipient', 'phone_private']);
        });
    }
};
