<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\SmsConversation;
use App\Models\Ticket;
use App\Models\Trunk;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\PbxMode;
use App\Services\PBX\PbxServiceMonitor;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly FreeSwitchService $pbx,
        private readonly ActiveCallService $calls,
        private readonly PbxServiceMonitor $services,
    ) {}

    public function index(Request $request): Response
    {
        $tenantId = TenantContext::selectedId($request);
        $pbx = PbxMode::fusionPbx() ? null : $this->pbxMetrics($tenantId);

        $totalExtensions = $this->readPersisted($tenantId, 'extensions', fn ($tenant) => Extension::forTenant($tenant)->count());
        $totalTrunks = $this->readPersisted($tenantId, 'trunks', fn ($tenant) => Trunk::forTenant($tenant)->count());
        $enabledTrunks = $this->readPersisted($tenantId, 'enabled trunks',
            fn ($tenant) => Trunk::forTenant($tenant)->where('enabled', true)->count());
        $callStats = $this->readPersisted($tenantId, 'call records', $this->callRecordStats(...));
        $openTickets = $this->readPersisted($tenantId, 'tickets', fn ($tenant) => Ticket::forTenant($tenant)->where('status', 'open')->count());
        $unreadSms = $this->readPersisted($tenantId, 'SMS conversations',
            fn ($tenant) => SmsConversation::forTenant($tenant)->where('status', 'new')->count());

        $trunks = $this->readPersisted($tenantId, 'gateway list', fn ($tenant) => Trunk::forTenant($tenant)
            ->select('id', 'name', 'sip_host', 'enabled')
            ->limit(10)
            ->get()
            ->map(fn ($trunk) => [
                'id'      => $trunk->id,
                'name'    => $trunk->name,
                'host'    => $trunk->sip_host,
                'enabled' => (bool) $trunk->enabled,
            ])->toArray());

        $dbHealthy    = $this->probeDb();
        $redisHealthy = $this->services->redisHealthy();

        return Inertia::render('Dashboard/Index', [
            'updateStatus' => $request->user()->isSystemOwner()
                ? app(\App\Http\Controllers\Server\OperationsController::class)->dashboardStatus($request) : null,
            'organization_selected' => $tenantId !== null,
            'stats' => [
                'extensions'             => $totalExtensions,
                'trunks'                 => $totalTrunks,
                'calls_today'            => $callStats['count'] ?? null,
                'open_tickets'           => $openTickets,
                'active_calls'           => $pbx['active_calls'] ?? null,
                'available_trunks'       => $enabledTrunks,
                'unread_sms'             => $unreadSms,
                'today_call_minutes'     => $callStats['minutes'] ?? null,
            ],
            'pbx_health' => $pbx['pbx_status'] ?? ['connected' => false],
            'call_volume_chart' => $callStats['chart'] ?? [],
            'recent_calls'      => $callStats['recent'] ?? [],
            'trunks'            => $tenantId === null ? [] : $trunks,
            'services'          => [
                'freeswitch' => $pbx['pbx_status']['connected'] ?? false,
                'database'   => $dbHealthy,
                'redis'      => $redisHealthy,
            ],
        ]);
    }

    private function callRecordStats(string $tenantId): array
    {
        $now = now();
        $today = $now->copy()->startOfDay();
        $calls = CallRecord::forTenant($tenantId)->where('started_at', '<=', $now);
        $todayCalls = (clone $calls)->where('started_at', '>=', $today);

        // 24-hour call volume chart (hourly buckets)
        $callVolumeChart = collect(range(0, 23))->map(function ($h) use ($today, $calls) {
            $hour = $today->copy()->addHours($h);
            $calls = (clone $calls)->where('started_at', '>=', $hour)
                ->where('started_at', '<', $hour->copy()->addHour());
            $total = $calls->count();
            $ans = $calls->whereNotNull('answered_at')->count();
            return ['hour' => $hour->format('H:00'), 'calls' => $total, 'answered' => $ans];
        })->toArray();

        // Recent calls formatted for the UI
        $recentCalls = $calls->latest('started_at')
            ->limit(10)
            ->get(['id', 'caller_id_number', 'caller_id_name', 'destination_number',
                   'duration_seconds', 'hangup_cause', 'started_at', 'answered_at'])
            ->map(fn($c) => [
                'id'                 => $c->id,
                'caller'             => $c->caller_id_number ?? '—',
                'caller_id_number'   => $c->caller_id_number ?? '',
                'destination'        => $c->destination_number ?? '—',
                'destination_number' => $c->destination_number ?? '',
                'duration'           => $c->duration_seconds
                                          ? gmdate('H:i:s', $c->duration_seconds)
                                          : '00:00:00',
                'duration_seconds'   => (int) ($c->duration_seconds ?? 0),
                'status'             => $c->hangup_cause === 'NORMAL_CLEARING' && $c->answered_at
                                          ? 'answered'
                                          : ($c->answered_at ? 'answered' : 'missed'),
                'started_at'         => $c->started_at?->format('Y-m-d H:i'),
            ]);

        return [
            'count' => $todayCalls->count(),
            'minutes' => (int) round($todayCalls->sum('duration_seconds') / 60),
            'chart' => $callVolumeChart,
            'recent' => $recentCalls,
        ];
    }

    private function readPersisted(?string $tenantId, string $source, callable $read): mixed
    {
        try {
            return $tenantId === null ? null : $read($tenantId);
        } catch (QueryException $exception) {
            // Avoid reporting SQL bindings in availability diagnostics.
            logger()->warning('Dashboard source could not be read', ['source' => $source, 'sqlstate' => $exception->getCode()]);

            return null;
        }
    }

    private function probeDb(): bool
    {
        try { return (int) DB::scalar('select 1') === 1; } catch (\Throwable) { return false; }
    }

    public function metrics(Request $request): JsonResponse
    {
        $tenantId = TenantContext::selectedId($request);
        $now = now();
        $metrics = [
            'calls_1h' => $this->readPersisted($tenantId, 'hourly call records',
                fn ($tenant) => CallRecord::forTenant($tenant)->whereBetween('started_at', [$now->copy()->subHour(), $now])->count()),
        ];

        if (!PbxMode::fusionPbx()) {
            $metrics += $this->pbxMetrics($tenantId);
        }

        return response()->json($metrics);
    }

    private function pbxMetrics(?string $tenantId): array
    {
        try {
            $status = $this->pbx->getStatus();
        } finally {
            $this->pbx->disconnect();
        }

        $connected = (bool) ($status['connected'] ?? false);

        $activeCalls = $connected
            ? $this->readPersisted($tenantId, 'active call organization', $this->calls->readCallCountForTenant(...))
            : null;

        return [
            'active_calls' => $activeCalls,
            'pbx_status' => [
                'connected' => $connected,
                'version' => $status['version'] ?? null,
            ],
        ];
    }
}
