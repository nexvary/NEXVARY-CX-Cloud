<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_call_reservations', function (Blueprint $table) {
            $table->timestamp('reserved_at')->nullable();
        });
        Schema::create('billing_hold_coverage', function (Blueprint $table) {
            $table->timestamp('since');
        });
        DB::table('billing_hold_coverage')->insert(['since' => now()]);
        Schema::create('billing_hold_history', function (Blueprint $table) {
            $table->id();
            $table->uuid('tenant_id');
            $table->uuid('billing_account_id');
            $table->uuid('call_uuid');
            $table->string('currency', 3);
            $table->decimal('amount', 18, 6);
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->index(['tenant_id', 'billing_account_id', 'currency', 'reserved_at'], 'hold_history_period');
        });
        // Existing holds have no defensible start. Never backdate from expiry.
        DB::statement('INSERT INTO billing_hold_history
            (tenant_id, billing_account_id, call_uuid, currency, amount, released_at)
            SELECT r.tenant_id, a.id, r.call_uuid, a.currency, r.reserved_amount, r.hold_released_at
            FROM outbound_call_reservations r JOIN billing_accounts a
              ON a.id = r.billing_account_id AND a.tenant_id = r.tenant_id WHERE r.reserved_amount > 0');
        $zone = DB::getPdo()->quote(config('app.timezone', 'UTC'));
        DB::unprepared(<<<SQL
            CREATE UNIQUE INDEX active_billing_hold ON billing_hold_history (tenant_id, call_uuid) WHERE released_at IS NULL;
            CREATE OR REPLACE FUNCTION record_billing_hold() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    INSERT INTO billing_hold_history
                        (tenant_id, billing_account_id, call_uuid, currency, amount, reserved_at, released_at)
                    SELECT NEW.tenant_id, a.id, NEW.call_uuid, a.currency, NEW.reserved_amount, NEW.reserved_at, NEW.hold_released_at
                    FROM billing_accounts a WHERE a.id = NEW.billing_account_id
                        AND a.tenant_id = NEW.tenant_id AND NEW.reserved_amount > 0;
                ELSIF OLD.hold_released_at IS NULL THEN
                    UPDATE billing_hold_history SET released_at = CASE WHEN TG_OP = 'DELETE'
                        THEN timezone(TG_ARGV[0], clock_timestamp()) ELSE NEW.hold_released_at END
                    WHERE tenant_id = OLD.tenant_id AND call_uuid = OLD.call_uuid
                        AND billing_account_id = OLD.billing_account_id AND released_at IS NULL;
                END IF;
                RETURN NULL;
            END
            $$;
            CREATE TRIGGER track_billing_hold AFTER INSERT OR UPDATE OF hold_released_at OR DELETE
              ON outbound_call_reservations FOR EACH ROW EXECUTE FUNCTION record_billing_hold($zone);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER track_billing_hold ON outbound_call_reservations; DROP FUNCTION record_billing_hold()');
        Schema::dropIfExists('billing_hold_history');
        Schema::dropIfExists('billing_hold_coverage');
        Schema::table('outbound_call_reservations', fn (Blueprint $table) => $table->dropColumn('reserved_at'));
    }
};
