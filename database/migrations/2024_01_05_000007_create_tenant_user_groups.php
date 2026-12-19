<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_user_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->enum('role', ['admin', 'agent']);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->uuid('group_id')->nullable();
            $table->index(['tenant_id', 'group_id']);
            $table->foreign(['tenant_id', 'group_id'])
                ->references(['tenant_id', 'id'])->on('tenant_user_groups');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'group_id']);
            $table->dropIndex(['tenant_id', 'group_id']);
            $table->dropColumn('group_id');
        });

        Schema::dropIfExists('tenant_user_groups');
    }
};
