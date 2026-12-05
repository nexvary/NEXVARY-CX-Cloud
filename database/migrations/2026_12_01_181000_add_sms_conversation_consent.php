<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_conversations', function (Blueprint $table): void {
            $table->timestamp('opted_out_at')->nullable();
            $table->timestamp('consent_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sms_conversations', function (Blueprint $table): void {
            $table->dropColumn(['opted_out_at', 'consent_updated_at']);
        });
    }
};
