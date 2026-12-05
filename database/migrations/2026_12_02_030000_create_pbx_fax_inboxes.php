<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pbx_fax_inboxes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->index(['tenant_id', 'enabled', 'name']);
        });

        Schema::create('pbx_fax_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('inbox_id')->constrained('pbx_fax_inboxes')->restrictOnDelete();
            $table->uuid('call_uuid');
            $table->boolean('received');
            $table->unsignedSmallInteger('pages');
            $table->timestamp('finished_at');
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'call_uuid']);
            $table->index(['tenant_id', 'inbox_id', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pbx_fax_receipts');
        Schema::dropIfExists('pbx_fax_inboxes');
    }
};
