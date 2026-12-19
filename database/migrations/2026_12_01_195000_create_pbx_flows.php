<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pbx_flows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 128);
            $table->json('draft');
            $table->unsignedInteger('draft_version')->default(1);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'name']);
        });
        Schema::create('pbx_flow_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('pbx_flow_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('name', 128);
            $table->json('graph');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->unique(['pbx_flow_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pbx_flow_revisions');
        Schema::dropIfExists('pbx_flows');
    }
};
