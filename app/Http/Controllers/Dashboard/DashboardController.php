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
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly FreeSwitchService $pbx,
        private readonly ActiveCallService $calls,
    ) {}

    public function index(Request $request): Response
    {
        $tenantId = TenantContext::selectedId($request);
        $pbx = PbxMode::fusionPbx() ? null : $this->pbxMetrics($tenantId);

        $calls = $this->scopeToOrganization(CallRecord::query(), $tenantId);
        $trunkQuery = $this->scopeToOrganization(Trunk::query(), $tenantId);
        $today = now()->startOfDay();
        $todayCalls = (clone $calls)->where('started_at', '>=', $today)
            ->where('started_at', '<', $today->copy()->addDay());
        $totalExtensions = $tenantId === null ? null : $this->scopeToOrganization(Extension::query(), $tenantId)->count();
        $totalTrunks = $tenantId === null ? null : (clone $trunkQuery)->count();
        $enabledTrunks = $tenantId === null ? null : (clone $trunkQuery)->where('enabled', true)->count();
        $callsToday = $tenantId === null ? null : (clone $todayCalls)->count();
        $minutesToday = $tenantId === null ? null : (int) round($todayCalls->sum('duration_seconds') / 60);
        $openTickets = $tenantId === null ? null : $this->scopeToOrganization(Ticket::query(), $tenantId)->where('status', 'open')->count();
        $unreadSms = $tenantId === null ? null : $this->scopeToOrganization(SmsConversation::query(), $tenantId)->where('status', 'new')->count();

        // 24-hour call volume chart (hourly buckets)
        $callVolumeChart = $tenantId === null ? [] : collect(range(0, 23))->map(function ($h) use ($today, $calls) {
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

        $trunks = $trunkQuery->select('id', 'name', 'sip_host', 'enabled')
            ->limit(10)
            ->get()
            ->map(fn ($t) => [
                'id'      => $t->id,
                'name'    => $t->name,
                'host'    => $t->sip_host,
                'enabled' => (bool) $t->enabled,
            ])->toArray();

        $dbHealthy    = $this->probeDb();
        $redisHealthy = $this->probeRedis();

        return Inertia::render('Dashboard/Index', [
            'organization_selected' => $tenantId !== null,
            'stats' => [
                'extensions'             => $totalExtensions,
                'trunks'                 => $totalTrunks,
                'calls_today'            => $callsToday,
                'open_tickets'           => $openTickets,
                'active_calls'           => $pbx['active_calls'] ?? null,
                'available_trunks'       => $enabledTrunks,
                'unread_sms'             => $unreadSms,
                'today_call_minutes'     => $minutesToday,
            ],
            'pbx_health' => $pbx['pbx_status'] ?? ['connected' => false],
            'call_volume_chart' => $callVolumeChart,
            'recent_calls'      => $recentCalls,
            'trunks'            => $trunks,
            'services'          => [
                'freeswitch' => $pbx['pbx_status']['connected'] ?? false,
                'database'   => $dbHealthy,
                'redis'      => $redisHealthy,
            ],
        ]);
    }

    private function scopeToOrganization(Builder $query, ?string $tenantId): Builder
    {
        return $query->whereIn('tenant_id', $tenantId === null ? [] : [$tenantId]);
    }

    private function probeDb(): bool
    {
        try { return (int) DB::scalar('select 1') === 1; } catch (\Throwable) { return false; }
    }

    private function probeRedis(): bool
    {
        try { return (string) Redis::connection()->ping() === 'PONG'; } catch (\Throwable) { return false; }
    }

    public function metrics(Request $request): JsonResponse
    {
        $tenantId = TenantContext::selectedId($request);
        $now = now();
        $metrics = [
            'calls_1h' => $tenantId === null ? null : $this->scopeToOrganization(CallRecord::query(), $tenantId)
                ->whereBetween('started_at', [$now->copy()->subHour(), $now])->count(),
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

        $calls = $connected ? $this->calls->readCallsForTenant($tenantId) : null;

        return [
            'active_calls' => $calls === null ? null : count($calls),
            'pbx_status' => [
                'connected' => $connected,
                'version' => $status['version'] ?? null,
            ],
        ];
    }
}
