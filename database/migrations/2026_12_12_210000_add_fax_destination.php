<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pbx_fax_jobs', function (Blueprint $table) {
            // Null remains a local extension. Never convert a deleted route to a local job.
            $table->string('destination', 16)->nullable();
            // Leave extension_id null so old dispatchers cannot fax the billing source on rollback.
            $table->foreignUuid('fax_source_id')->nullable()->constrained('extensions')->nullOnDelete();
            $table->uuid('fax_route_id')->nullable();
            $table->uuid('fax_trunk_id')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('pbx_fax_jobs')->whereNotNull('destination')->exists()) {
            throw new RuntimeException('Preserve external fax history before reversing this migration.');
        }
        Schema::table('pbx_fax_jobs', fn (Blueprint $table) => $table->dropColumn(['destination', 'fax_source_id', 'fax_route_id', 'fax_trunk_id']));
    }
};
