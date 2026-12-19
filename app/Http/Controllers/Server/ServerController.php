<?php

namespace App\Http\Controllers\Server;

use App\Data\SipProviderPresets;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\ManagedFusionPbxGateway;
use App\Services\PBX\PbxMode;
use App\Services\PBX\PbxServiceMonitor;
use App\Services\Telnyx\TelnyxService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ServerController extends Controller
{
    public function __construct(private readonly FreeSwitchService $pbx) {}

    public function index(Request $request, PbxServiceMonitor $monitor): Response
    {
        $fusionPbx = PbxMode::fusionPbx();
        $platform = $request->user()->isPlatformAdministrator();
        abort_unless($platform || $request->user()->tenant_id !== null, 403);

        try {
            $pbxStatus = $this->pbx->getStatus();
            if (!$platform) {
                $pbxStatus = ['connected' => $pbxStatus['connected']];
            } elseif ($fusionPbx) {
                unset($pbxStatus['raw']);
                $pbxStatus['active_calls'] = $pbxStatus['connected'] ? $this->pbx->readActiveCallCount() : null;
            }
        } finally {
            $this->pbx->disconnect();
        }

        $metrics = $this->serviceAvailability($pbxStatus['connected']);
        if ($platform) {
            $metrics['host'] = $this->collectHostMetrics($request);
        }

        return Inertia::render('Settings/Server', [
            'fusionPbx' => $fusionPbx,
            'canRestart' => !$fusionPbx && $platform,
            'pbx'     => $pbxStatus,
            'metrics' => $metrics,
            'monitoring' => $platform ? $monitor->latest() : null,
        ]);
    }

    public function integrations(Request $request): Response
    {
        $fusionPbx = PbxMode::fusionPbx();
        $url = filter_var(config('nexvary.freeswitch.fusionpbx_admin_url'), FILTER_VALIDATE_URL);
        $parts = $url ? parse_url($url) : [];

        $gatewayManagementAvailable = !$fusionPbx || ManagedFusionPbxGateway::available();

        return Inertia::render('Settings/Integrations', [
            'telnyx_configured' => TelnyxService::configured(),
            'gatewayManagementAvailable' => $gatewayManagementAvailable,
            'canAddGateway' => $gatewayManagementAvailable && TenantContext::selectedId($request) !== null,
            'sipProviders' => array_values(array_map(
                static fn (array $preset): array => [
                    'key' => $preset['key'],
                    'label' => $preset['label'],
                    'docsUrl' => $preset['docs_url'],
                ],
                SipProviderPresets::documented(),
            )),
            'fusionPbx' => $fusionPbx,
            'fusionPbxAdminUrl' => $fusionPbx && ($parts['scheme'] ?? null) === 'https'
                && !isset($parts['user']) && !isset($parts['query']) && !isset($parts['fragment'])
                ? $url : null,
        ]);
    }

    private function serviceAvailability(bool $pbxConnected): array
    {
        $pgOk = false;
        try {
            $pgOk = (int) DB::scalar('SELECT 1') === 1;
        } catch (\Throwable) {}

        $usesRedis = config('session.driver') === 'redis'
            || config('cache.stores.' . config('cache.default') . '.driver') === 'redis'
            || config('queue.connections.' . config('queue.default') . '.driver') === 'redis';
        $redisOk = null;
        if ($usesRedis) {
            $redisOk = false;
            try {
                \Illuminate\Support\Facades\Redis::ping();
                $redisOk = true;
            } catch (\Throwable) {}
        }

        return [
            'postgresql' => $pgOk,
            'redis' => $redisOk,
            'freeswitch' => $pbxConnected,
            'timestamp' => now()->toIso8601String(),
        ];
    }

    private function collectHostMetrics(Request $request): array
    {
        $isWindows = PHP_OS_FAMILY === 'Windows';

        // CPU / load
        $loadAvg = $isWindows ? [] : (sys_getloadavg() ?: []);
        $cpuPercent = null;
        if (!$isWindows) {
            $stat1 = $this->readCpuStat();
            usleep(100_000);
            $stat2 = $this->readCpuStat();
            if ($stat1 && $stat2 && min(count($stat1), count($stat2)) >= 8) {
                $idle1  = $stat1[3] + $stat1[4];
                $total1 = array_sum(array_slice($stat1, 0, 8));
                $idle2  = $stat2[3] + $stat2[4];
                $total2 = array_sum(array_slice($stat2, 0, 8));
                $dtotal = $total2 - $total1;
                $didle  = $idle2 - $idle1;
                $cpuPercent = $dtotal > 0 ? (int) round((1 - $didle / $dtotal) * 100) : null;
            }
        }

        // RAM
        $ramTotal   = 0;
        $ramUsed    = 0;
        $ramPercent = null;
        if (!$isWindows && ($memInfo = @file_get_contents('/proc/meminfo'))) {
            preg_match('/MemTotal:\s+(\d+)/', $memInfo, $mt);
            preg_match('/MemAvailable:\s+(\d+)/', $memInfo, $ma);
            if ($mt && $ma && (int) $mt[1] > 0) {
                $ramTotal   = (int) $mt[1];
                $ramUsed    = $ramTotal - (int) $ma[1];
                $ramPercent = (int) round($ramUsed / $ramTotal * 100);
            }
        }

        // Disk
        $diskTotal   = 0;
        $diskUsed    = 0;
        $diskPercent = null;
        $freeSpace   = @disk_free_space('/');
        $totalSpace  = @disk_total_space('/');
        if ($freeSpace !== false && $totalSpace > 0) {
            $diskTotal   = (int) round($totalSpace / 1073741824);
            $diskUsed    = (int) round(($totalSpace - $freeSpace) / 1073741824);
            $diskPercent = (int) round((1 - $freeSpace / $totalSpace) * 100);
        }

        $uptimeRaw = @file_get_contents('/proc/uptime', false, null, 0, 128);
        $uptime = is_string($uptimeRaw) && preg_match('/^([0-9]+)\./', $uptimeRaw, $uptimeMatch)
            ? (int) $uptimeMatch[1] : null;
        $network = $this->readNetworkTotals();
        $server = $request->server('SERVER_SOFTWARE');

        return [
            'uptime_seconds' => $uptime,
            'network' => $network,
            'php_fpm' => PHP_SAPI === 'fpm-fcgi' ? PHP_VERSION : null,
            'nginx' => is_string($server) && preg_match('/^nginx(?:\/[0-9.]+)?$/D', $server) ? $server : null,
            'cpu_percent'   => $cpuPercent,
            'load_avg'      => array_map(fn($v) => round($v, 2), $loadAvg),
            'ram_total_kb'  => $ramTotal,
            'ram_used_kb'   => $ramUsed,
            'ram_percent'   => $ramPercent,
            'disk_total_gb' => $diskTotal,
            'disk_used_gb'  => $diskUsed,
            'disk_percent'  => $diskPercent,
            'php_version'   => PHP_VERSION,
            'os'            => php_uname('s') . ' ' . php_uname('r'),
        ];
    }

    private function readNetworkTotals(): ?array
    {
        $report = @file('/proc/net/dev', FILE_IGNORE_NEW_LINES);
        if (!$report || count($report) <= 2) {
            return null;
        }

        $received = $sent = $interfaces = 0;
        foreach (array_slice($report, 2) as $row) {
            if (!preg_match('/^\s*([^:]+):\s*(.+)$/', $row, $match) || trim($match[1]) === 'lo') {
                continue;
            }
            $fields = preg_split('/\s+/', trim($match[2]));
            if (count($fields) !== 16 || !ctype_digit($fields[0]) || !ctype_digit($fields[8])) {
                continue;
            }
            $interfaces++;
            $received += (int) $fields[0];
            $sent += (int) $fields[8];
        }

        return $interfaces ? ['received_bytes' => $received, 'sent_bytes' => $sent] : null;
    }

    private function readCpuStat(): array|false
    {
        $data = @file_get_contents('/proc/stat');
        if (!$data) {
            return false;
        }
        preg_match('/^cpu\s+(.+)/m', $data, $m);

        return $m ? array_map('intval', explode(' ', trim($m[1]))) : false;
    }

    public function restartFreeswitch(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);

        try {
            $reply = $this->pbx->bgapi('fsctl shutdown restart');
        } finally {
            $this->pbx->disconnect();
        }

        $accepted = is_string($reply)
            && preg_match('/^Reply-Text:[ \t]*\+OK Job-UUID:[ \t]*([0-9a-f-]+)[ \t]*\r?$/mi', $reply, $match)
            && Str::isUuid($match[1]);

        if ($request->expectsJson()) {
            return response()->json(['acknowledged' => $accepted], $accepted ? 202 : 503);
        }

        return redirect()->route('settings.server')->with(
            $accepted ? 'success' : 'error',
            $accepted
                ? __('FreeSWITCH accepted the restart request.')
                : __('FreeSWITCH did not acknowledge the restart request. Check service status before retrying.')
        );
    }

    public function saveOrganization(Request $request): RedirectResponse
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId === null, 403);
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'timezone' => ['nullable', 'string', 'max:100'],
            'locale'   => ['nullable', 'string', 'max:10'],
            'country'  => ['nullable', 'string', 'max:10'],
        ]);

        DB::transaction(function () use ($tenantId, $validated) {
            $tenant = Tenant::query()->where('status', 'active')->lockForUpdate()->findOrFail($tenantId);
            $update = ['name' => $validated['name']];
            foreach (['timezone', 'locale'] as $field) {
                if (!empty($validated[$field])) {
                    $update[$field] = $validated[$field];
                }
            }
            if (!empty($validated['country'])) {
                $update['settings'] = array_replace($tenant->settings ?? [], ['country' => $validated['country']]);
            }
            $tenant->update($update);
        });

        return redirect()->route('settings.organization')
                         ->with('success', 'Organization settings saved.');
    }
}
