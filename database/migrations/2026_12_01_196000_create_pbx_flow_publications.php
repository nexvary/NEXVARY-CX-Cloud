<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pbx_flows', function (Blueprint $table): void {
            $table->unsignedInteger('applied_version')->nullable();
        });
        Schema::create('pbx_flow_publications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('pbx_flow_id')->constrained()->restrictOnDelete();
            $table->uuid('previous_id')->nullable();
            $table->unsignedInteger('version');
            $table->string('domain', 253);
            $table->string('kind', 16);
            $table->string('state', 16);
            $table->text('compiled_xml');
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pbx_flow_id', 'state']);
            $table->index(['state', 'updated_at']);
        });
        Schema::table('pbx_flow_publications', function (Blueprint $table): void {
            $table->foreign('previous_id')->references('id')->on('pbx_flow_publications')->restrictOnDelete();
        });
        Schema::table('pbx_flows', function (Blueprint $table): void {
            $table->foreignUuid('applied_publication_id')->nullable()->constrained('pbx_flow_publications')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pbx_flows', fn (Blueprint $table) => $table->dropConstrainedForeignId('applied_publication_id'));
        Schema::dropIfExists('pbx_flow_publications');
        Schema::table('pbx_flows', fn (Blueprint $table) => $table->dropColumn('applied_version'));
    }
};
