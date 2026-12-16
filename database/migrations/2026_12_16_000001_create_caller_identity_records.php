<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caller_identity_revisions', function (Blueprint $table) {
            $table->uuid('tenant_id');
            $table->integer('revision');
            $table->uuid('operation');
            $table->uuid('actor');
            $table->string('action', 32);
            $table->text('snapshot');
            $table->char('seal', 64);
            $table->timestampTz('created_at');
            $table->primary(['tenant_id', 'revision']);
            $table->unique(['tenant_id', 'operation']);
        });
        Schema::create('caller_identity_decisions', function (Blueprint $table) {
            $table->uuid('tenant_id');
            $table->uuid('call_id');
            $table->uuid('gateway');
            $table->uuid('route');
            $table->uuid('line');
            $table->uuid('identity');
            $table->uuid('rule')->nullable();
            $table->string('requested', 36);
            $table->integer('revision');
            $table->char('correlation', 32);
            $table->boolean('privacy');
            $table->timestampTz('created_at');
            $table->primary(['tenant_id', 'call_id']);
            $table->unique(['tenant_id', 'correlation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caller_identity_decisions');
        Schema::dropIfExists('caller_identity_revisions');
    }
};
