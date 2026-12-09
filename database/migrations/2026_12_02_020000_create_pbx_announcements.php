<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pbx_announcements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('duration_ms');
            $table->string('sha256', 64);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->index(['tenant_id', 'enabled', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pbx_announcements');
    }
};
