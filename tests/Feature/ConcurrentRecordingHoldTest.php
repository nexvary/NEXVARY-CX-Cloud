<?php

use App\Models\CallRecord;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\RecordingService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

// Two processes need committed fixtures. Only truncate an opted-in disposable test database.
$isolated = (getenv('GITHUB_ACTIONS') === 'true' || getenv('CX_RECORDING_RACE_TEST') === '1')
    && getenv('DB_HOST') === '127.0.0.1' && getenv('DB_DATABASE') === 'nexvary_cx_test'
    && getenv('DB_CONNECTION') === 'pgsql' && !getenv('DB_URL') && !getenv('DATABASE_URL');
if ($isolated) {
    uses(Tests\TestCase::class, DatabaseTruncation::class);
    afterEach(function () {
        $this->truncateDatabaseTables();
    });
}

it('serializes legal hold and retention on the same recording', function (bool $holdFirst) {
    $tenant = Tenant::factory()->create(['settings' => [RecordingService::RETENTION_SETTING => 30]]);
    $actor = User::factory()->create(['tenant_id' => $tenant->id]);
    $call = CallRecord::create([
        'tenant_id' => $tenant->id, 'uuid' => (string) Str::uuid(), 'direction' => 'inbound',
        'caller_id_number' => '1001', 'destination_number' => '1002', 'recording_path' => 'synthetic.wav',
        'started_at' => now()->subDays(40)->subMinute(), 'ended_at' => now()->subDays(40),
    ]);
    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    Illuminate\Support\Facades\DB::selectOne("SELECT set_config('application_name', ?, false)", [$argv[1]]);
    $service = app(App\Services\PBX\RecordingService::class);
    if ($argv[4] === 'retention') {
        echo $service->requestDeletion($argv[2], $argv[3], null) === null ? 'held' : 'queued';
    } else {
        try {
            $service->hold(App\Models\Tenant::findOrFail($argv[2]), $argv[3], $argv[4], true);
            echo 'accepted';
        } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
            echo $e->getStatusCode();
        }
    }
    PHP;
    $label = 'cx-recording-'.Str::uuid();
    $process = new Process([PHP_BINARY, '-r', $worker, $label, $tenant->id, $call->id,
        $holdFirst ? 'retention' : $actor->id], base_path());
    try {
        DB::transaction(function () use ($holdFirst, $tenant, $actor, $call, $label, $process) {
            $service = app(RecordingService::class);
            if ($holdFirst) {
                $service->hold($tenant, $call->id, $actor->id, true);
            } else {
                expect($service->requestDeletion($tenant->id, $call->id, null))->not->toBeNull();
            }
            $process->setTimeout(30)->start();
            $until = microtime(true) + 15;
            do {
                usleep(50000);
                DB::select('SELECT pg_stat_clear_snapshot()');
                $blocked = DB::table('pg_stat_activity')->where('application_name', $label)
                    ->whereRaw('pg_backend_pid() = ANY(pg_blocking_pids(pid))')->exists();
            } while (!$blocked && $process->isRunning() && microtime(true) < $until);
            expect($blocked)->toBeTrue();
        });
        expect($process->wait())->toBe(0)
            ->and(trim($process->getOutput()))->toBe($holdFirst ? 'held' : '409');
        $key = ['record_id' => $call->id, 'tenant_id' => $tenant->id];
        expect(DB::table('recording_holds')->where($key)->exists())->toBe($holdFirst)
            ->and(DB::table('recording_deletions')->where($key)->exists())->toBe(!$holdFirst)
            ->and(DB::table('recording_access_events')->where($key)->where('action', 'hold')->count())
            ->toBe($holdFirst ? 1 : 0);
    } finally {
        $process->stop(1);
    }
})->with(['hold first' => [true], 'retention first' => [false]])
    ->skip(!$isolated, 'Requires disposable PostgreSQL and explicit recording race test opt-in');
