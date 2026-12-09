<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_invoice_entries', function (Blueprint $table): void {
            $table->foreignUuid('billing_ledger_entry_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignUuid('invoice_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invoice_entries');
    }
};
