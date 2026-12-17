<?php

use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // Roll back the newer composite callback FK before exercising its parent migration.
    (require database_path('migrations/2026_12_18_000001_contact_center.php'))->down();
    $this->membershipMigration = require database_path('migrations/2024_01_05_000006_create_call_queue_memberships.php');
    $this->tenant = Tenant::factory()->create();
    $this->other = Tenant::factory()->create();
    $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id]));
    $this->queue = CallQueue::create(['tenant_id' => $this->tenant->id, 'name' => 'Support', 'extension' => '6100']);
});

it('retries after the PostgreSQL migration transaction is interrupted before commit', function () {
    $this->membershipMigration->down();
    $extension = Extension::factory()->create(['tenant_id' => $this->tenant->id]);
    CallAgent::factory()->create(['tenant_id' => $this->tenant->id, 'extension_id' => $extension->id]);
    DB::table('queue_agents')->insert([
        'id' => Str::uuid(), 'queue_id' => $this->queue->id, 'extension_id' => $extension->id,
    ]);

    expect(fn () => DB::transaction(function () {
        $this->membershipMigration->up();
        expect(DB::table('call_queue_memberships')->count())->toBe(1);
        throw new RuntimeException('Interrupted before commit.');
    }))->toThrow(RuntimeException::class, 'Interrupted before commit.');
    expect(Schema::hasTable('call_queue_memberships'))->toBeFalse()
        ->and(DB::table('queue_agents')->count())->toBe(1);

    $this->membershipMigration->up();
    expect(DB::table('call_queue_memberships')->count())->toBe(1);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Requires PostgreSQL transactional DDL.');

it('uses the canonical relationship in both directions and rejects foreign membership at the database', function () {
    $agent = CallAgent::factory()->create(['tenant_id' => $this->tenant->id]);
    $foreign = CallAgent::factory()->create(['tenant_id' => $this->other->id]);
    $this->queue->agents()->attach($agent->id, ['tenant_id' => $this->tenant->id, 'priority' => 4, 'status' => 'on_break']);

    $queue = $agent->fresh('queues')->queues->sole();
    expect($queue->id)->toBe($this->queue->id)
        ->and($queue->pivot->priority)->toBe(4)
        ->and($queue->pivot->status)->toBe('on_break')
        ->and($this->queue->fresh('agents')->agents->sole()->id)->toBe($agent->id);

    expect(fn () => DB::transaction(fn () => $this->queue->agents()->attach(
        $foreign->id, ['tenant_id' => $this->tenant->id]
    )))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $this->queue->agents()->attach(
        $foreign->id, ['tenant_id' => $this->other->id]
    )))->toThrow(QueryException::class);
});

it('upgrades legacy extension memberships without losing duplicates, unresolved rows or history on rollback', function () {
    $this->membershipMigration->down();
    $extension = Extension::factory()->create(['tenant_id' => $this->tenant->id]);
    $unassigned = Extension::factory()->create(['tenant_id' => $this->tenant->id]);
    $ambiguous = Extension::factory()->create(['tenant_id' => $this->tenant->id]);
    $foreign = Extension::factory()->create(['tenant_id' => $this->other->id]);
    $agent = CallAgent::factory()->create(['tenant_id' => $this->tenant->id, 'extension_id' => $extension->id]);
    CallAgent::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'extension_id' => $ambiguous->id]);
    CallAgent::factory()->create(['tenant_id' => $this->other->id, 'extension_id' => $foreign->id]);

    foreach ([
        [$extension->id, 2, 'logged-in', '2024-02-01 00:00:00'],
        [$extension->id, 6, 'on-break', '2024-02-02 00:00:00'],
        [$unassigned->id, 8, 'logged-out', '2024-02-02 00:00:00'],
        [$ambiguous->id, 7, 'logged-in', '2024-02-02 00:00:00'],
        [$foreign->id, 9, 'logged-in', '2024-02-02 00:00:00'],
    ] as [$id, $priority, $status, $updated]) {
        DB::table('queue_agents')->insert([
            'id' => Str::uuid(), 'queue_id' => $this->queue->id, 'extension_id' => $id,
            'priority' => $priority, 'status' => $status, 'created_at' => '2024-01-01 00:00:00', 'updated_at' => $updated,
        ]);
    }
    $foreignQueue = CallQueue::create(['tenant_id' => $this->other->id, 'name' => 'Other', 'extension' => '6100']);
    $foreignHistory = Str::uuid()->toString();
    DB::table('queue_agents')->insert([
        'id' => $foreignHistory, 'queue_id' => $foreignQueue->id, 'extension_id' => $extension->id,
    ]);
    $historicalRows = DB::table('queue_agents')->orderBy('id')->get()->all();

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->membershipMigration->up();
        $membership = $this->queue->fresh('agents')->agents->sole();
        expect($membership->id)->toBe($agent->id)
            ->and($membership->pivot->priority)->toBe(6)
            ->and($membership->pivot->status)->toBe('on_break')
            ->and((string) $membership->pivot->updated_at)->toBe('2024-02-02 00:00:00');
        expect(Artisan::call('nexvary:pbx:report-unresolved-queue-memberships', ['tenant' => $this->tenant->id]))->toBe(0);
        $output = Artisan::output();
        $reasons = collect(explode("\n", trim($output)))
            ->map(fn (string $row) => json_decode($row, true, flags: JSON_THROW_ON_ERROR)['reason'])
            ->sort()->values()->all();
        expect($reasons)->toBe(['ambiguous_agent', 'extension_owner_mismatch', 'missing_agent'])
            ->and($output)->not->toContain($foreignHistory, $foreign->id);
        $this->membershipMigration->down();
        expect(Schema::hasTable('call_queue_memberships'))->toBeFalse()
            ->and(DB::table('queue_agents')->orderBy('id')->get()->all())->toEqual($historicalRows);
    }
});

it('imports the alternate agent layout and fails closed on an unknown layout', function () {
    $this->membershipMigration->down();
    Schema::rename('queue_agents', 'historical_queue_agents');
    Schema::create('queue_agents', function (Blueprint $table) {
        $table->id();
        $table->uuid('call_queue_id');
        $table->uuid('call_agent_id');
        $table->integer('penalty');
        $table->string('status');
        $table->timestamps();
    });
    $agent = CallAgent::factory()->create(['tenant_id' => $this->tenant->id]);
    $foreign = CallAgent::factory()->create(['tenant_id' => $this->other->id]);
    foreach ([$agent, $foreign] as $candidate) {
        DB::table('queue_agents')->insert([
            'call_queue_id' => $this->queue->id, 'call_agent_id' => $candidate->id,
            'penalty' => 11, 'status' => 'logged_in',
        ]);
    }
    $this->membershipMigration->up();
    $membership = $this->queue->fresh('agents')->agents->sole();
    expect($membership->id)->toBe($agent->id)
        ->and($membership->pivot->priority)->toBe(11)
        ->and($membership->pivot->status)->toBe('logged_in')
        ->and(DB::table('queue_agents')->count())->toBe(2);
    expect(Artisan::call('nexvary:pbx:report-unresolved-queue-memberships', ['tenant' => $this->tenant->id]))->toBe(0);
    $reported = json_decode(trim(Artisan::output()), true, flags: JSON_THROW_ON_ERROR);
    expect($reported['reason'])->toBe('agent_owner_mismatch')
        ->and(array_keys($reported))->toBe(['historical_id', 'queue_id', 'reason']);

    $this->membershipMigration->down();
    Schema::rename('queue_agents', 'alternate_queue_agents');
    expect(fn () => $this->membershipMigration->up())->toThrow(RuntimeException::class)
        ->and(Schema::hasTable('call_queue_memberships'))->toBeFalse()
        ->and(DB::table('alternate_queue_agents')->count())->toBe(2);
});
