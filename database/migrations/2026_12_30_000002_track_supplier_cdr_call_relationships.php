<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_records', function (Blueprint $table): void {
            $table->uuid('supplier_root_call_uuid')->nullable();
            $table->json('switch_bridge_peers')->nullable();
            $table->index(['tenant_id', 'supplier_root_call_uuid'], 'call_records_supplier_root_idx');
        });
    }

    public function down(): void
    {
        Schema::table('call_records', function (Blueprint $table): void {
            $table->dropIndex('call_records_supplier_root_idx');
            $table->dropColumn(['supplier_root_call_uuid', 'switch_bridge_peers']);
        });
    }
};
