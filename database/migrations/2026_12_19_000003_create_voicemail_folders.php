<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voicemail_folders', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('extension_id')->constrained()->cascadeOnDelete();
            $table->uuid('message_id');
            $table->string('folder', 12);
            $table->uuid('version');
            $table->timestampTz('updated_at');
            $table->primary(['tenant_id', 'extension_id', 'message_id'], 'vm_folder_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voicemail_folders');
    }
};
