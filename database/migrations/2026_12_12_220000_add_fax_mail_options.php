<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fax_email_preferences', function (Blueprint $table) {
            $table->timestamp('pdf_enabled_at')->nullable();
        });
        Schema::table('pbx_fax_jobs', function (Blueprint $table) {
            $table->string('report_fingerprint', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('pbx_fax_jobs', fn (Blueprint $table) => $table->dropColumn('report_fingerprint'));
        Schema::table('fax_email_preferences', fn (Blueprint $table) => $table->dropColumn('pdf_enabled_at'));
    }
};
