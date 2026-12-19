<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // NULL for every other account; the unique marker admits one owner.
            $table->unsignedSmallInteger('system_owner')->nullable()->unique();
        });
        Schema::create('platform_browser_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('device', 255);
            $table->unsignedBigInteger('generation');
            $table->timestamp('last_seen_at');
            $table->timestamp('revoked_at')->nullable();
            $table->index(['user_id', 'generation']);
        });

        // Upgrade the original wizard-created account where ownership is unambiguous.
        $roleMembers = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_type', User::class)->where('roles.name', 'superadmin')->where('roles.guard_name', 'web')
            ->select('model_id');
        $candidates = DB::table('users')->whereIn(DB::raw('CAST(users.id AS VARCHAR)'), $roleMembers)
            ->whereNull('tenant_id')
            ->whereNull('deleted_at')->where('active', true)->limit(2)->pluck('id');
        if ($candidates->count() === 1) {
            DB::table('users')->where('id', $candidates->first())->update(['system_owner' => 1]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'manage-platform-administrators')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('platform_browser_sessions');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['system_owner']);
            $table->dropColumn('system_owner');
        });
    }
};
