<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX domains_cdr_lower_name ON domains (LOWER(name))');
        DB::statement('CREATE INDEX tenants_cdr_lower_slug ON tenants (LOWER(slug))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX tenants_cdr_lower_slug');
        DB::statement('DROP INDEX domains_cdr_lower_name');
    }
};
