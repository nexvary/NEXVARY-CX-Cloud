<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fax_mail_claims', function (Blueprint $table) {
            $table->char('digest', 64)->primary();
            $table->uuid('tenant_id');
            $table->uuid('job_id')->unique();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('fax_mail_claims')->exists()) {
            throw new RuntimeException('Retain fax mail replay protection.');
        }
        Schema::drop('fax_mail_claims');
    }
};
