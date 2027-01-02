<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_records', function (Blueprint $t) {
            $t->string('recording_key_id', 32)->nullable();
        });
        Schema::table('device_outbox', function (Blueprint $t) {
            $t->string('notify_state', 32)->nullable();
            $t->uuid('notify_id')->nullable();
            $t->unsignedSmallInteger('notify_attempts')->default(0);
            $t->timestamp('notify_due')->nullable();
            $t->index(['notify_state', 'notify_due']);
        });
        Schema::create('fax_usage', function (Blueprint $t) {
            $t->uuid('tenant_id');
            $t->uuid('operation');
            $t->uuid('actor')->nullable();
            $t->uuid('department')->nullable();
            $t->string('direction', 8);
            $t->integer('pages');
            $t->bigInteger('bytes');
            $t->boolean('exceeded');
            $t->timestamp('created_at');
            $t->primary(['tenant_id', 'direction', 'operation']);
            $t->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('fax_usage')->exists() || DB::table('device_outbox')->whereNotNull('notify_state')->exists()
            || DB::table('call_records')->whereNotNull('recording_key_id')->exists()) {
            throw new RuntimeException('Retain RC5 usage and delivery receipts before rollback.');
        }
        Schema::drop('fax_usage');
        Schema::table('device_outbox', fn (Blueprint $t) => $t->dropColumn(['notify_state', 'notify_id', 'notify_attempts', 'notify_due']));
        Schema::table('call_records', fn (Blueprint $t) => $t->dropColumn('recording_key_id'));
    }
};
