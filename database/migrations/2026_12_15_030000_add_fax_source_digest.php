<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pbx_fax_jobs', function (Blueprint $table) {
            // Pre-upgrade jobs retain only their rendered TIFF digest.
            $table->string('source_sha256', 64)->nullable();
            $table->index(['tenant_id', 'actor_id', 'source_sha256']);
        });
    }

    public function down(): void
    {
        Schema::table('pbx_fax_jobs', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'actor_id', 'source_sha256']);
            $table->dropColumn('source_sha256');
        });
    }
};
