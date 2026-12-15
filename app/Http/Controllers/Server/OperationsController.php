<?php

namespace App\Http\Controllers\Server;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Mobile\ManagementScope;
use App\Services\PlatformBrowserSession;
use App\Services\RememberedMfaDevice;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OperationsController extends Controller
{
    private const PRESETS = ['quick', 'system-health', 'network-baseline', 'file-permissions', 'ssh-baseline', 'privilege-review', 'tls-certificate'];

    private const REPOSITORY = 'nexvary/NEXVARY-CX-Cloud';

    private const ACTIONS = ['reload-nginx', 'restart-cx', 'renew-certificate', 'backup', 'restore-backup', 'prepare-update', 'update', 'rollback', 'recover'];

    private const NATIVE_ACTIONS = ['prepare-update', 'update'];

    private const SOCKET = '/run/nexvary-cx-operations/control.sock';

    public function index(Request $request): Response
    {
        abort_unless($request->user()->isSystemOwner(), 403);

        $native = base_path() === '/var/www/nexvary-cx';

        $channel = $this->installedChannel($native);

        return Inertia::render('Settings/Operations', [
            'nativePanel' => $native,
            'phpRuntime' => \App\Services\PhpRuntimeReport::report(),
            'update' => $this->updateReport($channel),
            'managedOperations' => file_exists(self::SOCKET) ? ($native ? self::NATIVE_ACTIONS : self::ACTIONS) : [],
            'audit' => DB::table('audit_logs')->whereNull('tenant_id')
                ->where('action', 'operations.diagnostic.run')->latest()->limit(12)
                ->get(['id', 'created_at', 'new_values'])->map(static fn ($event) => [
                    'id' => $event->id,
                    'at' => $event->created_at,
                    'preset' => json_decode($event->new_values, true)['preset'] ?? null,
                ]),
        ]);
    }

    public function dashboardStatus(Request $request): array
    {
        abort_unless($request->user()->isSystemOwner(), 403);

        return $this->updateReport($this->installedChannel(base_path() === '/var/www/nexvary-cx'));
    }

    private function installedChannel(bool $native): string
    {
        $channel = $native ? trim((string) @file_get_contents(base_path('.nexvary-channel'), false, null, 0, 32)) : 'development';
        if (!in_array($channel, ['development', 'beta', 'stable', 'enterprise'], true)) {
            $channel = 'stable';
        }

        return $channel;
    }

    private function mobileOwner(Request $request): User
    {
        $owner = $request->user();
        abort_unless($owner->isSystemOwner() && $owner->tokenHasExplicitAbility(ManagementScope::OWNER_TOOLS), 403);

        return $owner;
    }

    private function browserTrust(User $owner): array
    {
        $rows = DB::table('mfa_devices')->where('user_id', $owner->id)
            ->where('expires_at', '>', now()->timestamp)->orderBy('digest')->pluck('expires_at', 'digest');

        // Confirm exactly the set shown to this phone. Never return a cookie or its stored digest.
        return [
            'count' => $rows->count(),
            'next_expiry' => $rows->isEmpty() ? null : (int) $rows->min(),
            'revision' => hash_hmac('sha256', json_encode([
                $owner->id, $owner->currentAccessToken()->getKey(), $rows,
            ], JSON_THROW_ON_ERROR), config('app.key')),
        ];
    }

    private function activeSessions(User $owner, int $idle): Builder
    {
        return DB::table('platform_browser_sessions')->where('user_id', $owner->id)
            ->where('generation', $owner->mfa_generation)->whereNull('revoked_at')
            ->where('last_seen_at', '>', now()->subMinutes($idle))
            ->latest('last_seen_at')->orderBy('id')->limit(21);
    }

    private function sessionRef(User $owner, string $id): string
    {
        // Stable during normal browser activity, scoped to one owner and one paired phone.
        return hash_hmac('sha256', json_encode([
            'end-session', $owner->id, $owner->currentAccessToken()->getKey(), $id,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function browserSessions(User $owner): array
    {
        abort_unless($owner->tokenHasExplicitAbility(ManagementScope::OWNER_SESSIONS), 403);
        $idle = PlatformBrowserSession::idleMinutes();
        $rows = $this->activeSessions($owner, $idle)->get(['id', 'device', 'last_seen_at']);

        return [
            'idle_minutes' => $idle,
            'more' => $rows->count() > 20,
            'items' => $rows->take(20)->map(function ($row) use ($owner) {
                // Only emit fixed labels. User-Agent is client supplied and can contain arbitrary text.
                $device = strtolower($row->device);
                $browser = match (true) {
                    str_contains($device, 'edg/') || str_contains($device, 'edga/') || str_contains($device, 'edgios/') => 'Edge',
                    str_contains($device, 'opr/') => 'Opera',
                    str_contains($device, 'firefox/') || str_contains($device, 'fxios/') => 'Firefox',
                    str_contains($device, 'chrome/') || str_contains($device, 'crios/') => 'Chrome',
                    str_contains($device, 'safari/') => 'Safari',
                    default => null,
                };
                $os = match (true) {
                    str_contains($device, 'android') => 'Android',
                    str_contains($device, 'iphone') || str_contains($device, 'ipad') => 'iOS',
                    str_contains($device, 'windows') => 'Windows',
                    str_contains($device, 'macintosh') => 'macOS',
                    str_contains($device, 'linux') => 'Linux',
                    default => null,
                };

                return [
                    'ref' => $this->sessionRef($owner, $row->id),
                    'device' => implode(' · ', array_filter([$browser, $os])),
                    'seen' => \Illuminate\Support\Carbon::parse($row->last_seen_at)->timestamp,
                ];
            })->values()->all(),
        ];
    }

    private function lockedMobileOwner(User $owner): User
    {
        $current = User::query()->lockForUpdate()->findOrFail($owner->id);
        $token = $current->tokens()->whereKey($owner->currentAccessToken()->getKey())
            ->where('expires_at', '>', now())->lockForUpdate()->first();
        abort_unless($current->active && $current->isSystemOwner() && $token
            && ManagementScope::matchesConsole($current, $token->abilities), 403);

        return $current->withAccessToken($token);
    }

    public function mobileEndSession(Request $request): JsonResponse
    {
        $owner = $this->mobileOwner($request);
        abort_unless($owner->tokenHasExplicitAbility(ManagementScope::OWNER_SESSIONS), 403);
        abort_unless($request->isJson() && !$request->query->count() && array_keys($request->all()) === ['ref'], 422);
        $input = $request->validate(['ref' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D']]);
        DB::transaction(function () use ($request, $owner, $input) {
            $current = $this->lockedMobileOwner($owner);
            $idle = PlatformBrowserSession::idleMinutes();
            $session = $this->activeSessions($current, $idle)->lockForUpdate()->get(['id'])->take(20)
                ->first(fn ($row) => hash_equals($this->sessionRef($current, $row->id), $input['ref']));
            abort_unless($session, 409);
            PlatformBrowserSession::revoke($request, $current, $session->id);
        });

        return response()->json(['revoked' => true])->header('Cache-Control', 'private, no-store');
    }

    public function mobileOverview(Request $request): JsonResponse
    {
        $owner = $this->mobileOwner($request);
        $report = $this->updateReport($this->installedChannel(base_path() === '/var/www/nexvary-cx'));

        return response()->json([
            'installed' => $report['installed'], 'channel' => $report['channel'],
            'maintenance' => $report['maintenance'],
            'access_until' => $owner->currentAccessToken()->expires_at?->timestamp,
            'browsers' => $this->browserTrust($owner),
            'sessions' => $this->browserSessions($owner),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function mobileQuickCheck(Request $request): JsonResponse
    {
        $this->mobileOwner($request);
        abort_if($request->all() !== [], 422);

        return $this->diagnosticReport($request, 'quick');
    }

    public function mobileForgetBrowsers(Request $request): JsonResponse
    {
        $owner = $this->mobileOwner($request);
        $input = $request->validate(['revision' => ['required', 'string', 'size:64']]);
        DB::transaction(function () use ($request, $owner, $input) {
            $current = $this->lockedMobileOwner($owner);
            $trust = $this->browserTrust($current);
            abort_unless($trust['count'] > 0 && hash_equals($trust['revision'], $input['revision']), 409);
            RememberedMfaDevice::revokeTrust($request, $current);
        });

        return response()->json(['revoked' => true])->header('Cache-Control', 'private, no-store');
    }

    public function managedStatus(Request $request): JsonResponse
    {
        abort_unless($request->user()->isSystemOwner(), 403);

        return response()->json($this->managedRequest('status'))->header('Cache-Control', 'private, no-store');
    }

    public function runManaged(Request $request): JsonResponse
    {
        $owner = $request->user();
        abort_unless($owner->isSystemOwner() && $owner->mfa_enabled && filled($owner->mfa_secret), 403);
        $native = base_path() === '/var/www/nexvary-cx';
        $tagged = $native ? 'prepare-update,update' : 'prepare-update';
        $input = $request->validate([
            'action' => ['required', Rule::in($native ? self::NATIVE_ACTIONS : self::ACTIONS)],
            'tag' => ["required_if:action,$tagged", "prohibited_unless:action,$tagged", 'nullable',
                'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]{0,96}\z/D'],
            'password' => ['required', 'current_password'],
            'code' => ['required', 'string', 'max:30'],
        ]);
        $codeKey = 'owner-operation:'.$owner->id.':'.hash_hmac('sha256', $input['code'], config('app.key'));
        if (!\App\Services\AccountFactor::verify($owner, $input['code'])
            || !Cache::add($codeKey, true, 90)) {
            throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
        }

        DB::table('audit_logs')->insert([
            'id' => Str::uuid(), 'user_id' => $owner->id, 'action' => 'operations.managed.requested',
            'model_type' => 'operations', 'new_values' => json_encode(['action' => $input['action']], JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $reply = $this->managedRequest($input['action'].(isset($input['tag']) ? ' '.$input['tag'] : ''));
        abort_unless(($reply['accepted'] ?? false) === true, 409);

        return response()->json(['accepted' => true], 202)->header('Cache-Control', 'private, no-store');
    }

    private function managedRequest(string $operation): array
    {
        $socket = @stream_socket_client('unix://'.self::SOCKET, $number, $message, 2);
        abort_unless($socket !== false, 503);
        try {
            stream_set_timeout($socket, 8);
            $request = $operation."\n";
            abort_unless(fwrite($socket, $request) === strlen($request), 503);
            $line = fgets($socket, 2048);
            $response = $line && str_ends_with($line, "\n") ? json_decode($line, true) : null;
            abort_unless(is_array($response), 503);

            return $response;
        } finally {
            fclose($socket);
        }
    }

    public function clock(): JsonResponse
    {
        return response()->json([
            'timestampMs' => now()->getTimestampMs(),
            'timeZone' => date_default_timezone_get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function diagnostics(Request $request): JsonResponse
    {
        abort_unless($request->user()->isSystemOwner(), 403);
        $input = $request->validate([
            'organization' => ['required', 'in:platform'],
            'workspace' => ['required', 'in:cx-cloud'],
            'operation' => ['required', 'in:capabilities,run'],
            'mode' => ['required_if:operation,run', 'in:local'],
            'preset' => ['required_if:operation,run', Rule::in(self::PRESETS)],
        ]);

        if ($input['operation'] === 'capabilities') {
            return response()->json(['local' => self::PRESETS, 'agent' => []])
                ->header('Cache-Control', 'private, no-store');
        }

        return $this->diagnosticReport($request, $input['preset']);
    }

    private function diagnosticReport(Request $request, string $preset): JsonResponse
    {
        $started = hrtime(true);
        $ids = $preset === 'quick' ? ['system-health', 'network-baseline', 'file-permissions'] : [$preset];
        $checks = array_map($this->inspect(...), $ids);
        DB::table('audit_logs')->insert([
            'id' => Str::uuid(),
            'user_id' => $request->user()->id,
            'action' => 'operations.diagnostic.run',
            'model_type' => 'operations',
            'new_values' => json_encode([
                'preset' => $preset,
                'results' => array_column($checks, 'status', 'id'),
            ], JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'scope' => 'local', 'preset' => $preset, 'freshness' => 'current',
            'durationMs' => (hrtime(true) - $started) / 1_000_000, 'checks' => $checks,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function inspect(string $id): array
    {
        $evidence = match ($id) {
            'system-health' => ['uptimeSeconds' => $this->uptime()],
            'network-baseline' => [
                'tcpListenerCount' => $this->localListeners(),
            ],
            'file-permissions' => [
                'worldWritableAppFiles' => $this->publicWritableFiles(),
            ],
            'ssh-baseline' => [
                'deniedFiles' => is_readable('/etc/ssh/sshd_config') ? 0 : 1,
            ],
            'privilege-review' => [
                'webRuntimeIsRoot' => function_exists('posix_geteuid') ? posix_geteuid() === 0 : null,
            ],
            'tls-certificate' => [
                'certificateValidDays' => $this->certificateValidDays(),
            ],
        };
        $review = ($evidence['worldWritableAppFiles'] ?? 0) > 0
            || ($evidence['webRuntimeIsRoot'] ?? false) || ($evidence['certificateValidDays'] ?? PHP_INT_MAX) < 14;
        $available = $id !== 'ssh-baseline' && !in_array(null, $evidence, true);

        return [
            'id' => $id,
            'status' => !$available ? 'unavailable' : ($review ? 'review' : 'completed'),
            'severity' => !$available ? 'Unknown' : ($review ? 'Medium' : 'Informational'),
            'confidence' => $available ? 'bounded' : 'unknown',
            'evidence' => $evidence,
        ];
    }

    private function uptime(): ?int
    {
        $value = @file_get_contents('/proc/uptime', false, null, 0, 128);
        return is_string($value) && preg_match('/^([0-9]+)\./D', $value, $matches) ? (int) $matches[1] : null;
    }

    private function localListeners(): ?int
    {
        $tcp = @file_get_contents('/proc/net/tcp', false, null, 0, 262_145);
        $tcp6 = @file_get_contents('/proc/net/tcp6', false, null, 0, 262_145);
        if ($tcp === false || $tcp6 === false || strlen($tcp) > 262_144 || strlen($tcp6) > 262_144) {
            return null;
        }

        return preg_match_all('/^\s*\d+:\s+[[:xdigit:]:]+\s+[[:xdigit:]:]+\s+0A\b/m', $tcp . $tcp6);
    }

    private function publicWritableFiles(): ?int
    {
        $permissions = array_map(static fn (string $path) => @fileperms($path), [
            base_path('.env'), base_path('composer.lock'), public_path('index.php'),
        ]);
        if (in_array(false, $permissions, true)) {
            return null;
        }

        return count(array_filter($permissions, static fn (int $mode) => ($mode & 0002) !== 0));
    }

    private function certificateValidDays(): ?int
    {
        $url = parse_url((string) config('app.url'));
        $host = $url['host'] ?? null;
        if (($url['scheme'] ?? null) !== 'https' || ($url['port'] ?? 443) !== 443
            || !is_string($host) || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return null;
        }

        $context = stream_context_create(['ssl' => [
            'peer_name' => $host,
            'verify_peer' => true,
            'verify_peer_name' => true,
            'capture_peer_cert' => true,
        ]]);
        $connection = @stream_socket_client('tcp://127.0.0.1:443', $number, $message, 2, STREAM_CLIENT_CONNECT, $context);
        if (!$connection) {
            return null;
        }
        stream_set_timeout($connection, 2);
        $verified = @stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $certificate = $verified === true ? (stream_context_get_options($connection)['ssl']['peer_certificate'] ?? null) : null;
        fclose($connection);

        $expires = $certificate ? (openssl_x509_parse($certificate)['validTo_time_t'] ?? null) : null;

        return is_int($expires) ? (int) floor(($expires - time()) / 86400) : null;
    }

    public function releases(Request $request): JsonResponse
    {
        abort_unless($request->user()->isSystemOwner(), 403);
        $channel = $request->validate(['channel' => ['required', 'in:stable,beta,development,enterprise']])['channel'];
        $report = $this->updateReport($channel);

        try {
            $published = Cache::remember('cx-release-index-v1', 120, static fn () =>
                Http::acceptJson()->connectTimeout(2)->timeout(6)->withoutRedirecting()
                    ->get('https://api.github.com/repos/' . self::REPOSITORY . '/releases', ['per_page' => 25])
                    ->throw()->json()
            );
        } catch (\Exception) {
            abort(503, 'Release index unavailable.');
        }

        $report['releases'] = [];
        $report['managedReleases'] = [];
        $entries = collect(is_array($published) ? $published : [])
            ->filter(fn ($entry) => is_array($entry) && is_string($entry['published_at'] ?? null))
            ->sortByDesc('published_at', SORT_STRING);
        foreach ($entries as $release) {
            $tag = $release['tag_name'] ?? '';
            if (($release['draft'] ?? true) || !is_string($tag) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,96}$/D', $tag)
                || !is_string($release['published_at'] ?? null)
                || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $release['published_at'])
                || !(($channel === 'development' && ($release['prerelease'] ?? false) && str_contains($tag, 'engineering'))
                    || ($channel === 'beta' && ($release['prerelease'] ?? false) && !str_contains($tag, 'engineering'))
                    || ($channel === 'stable' && !($release['prerelease'] ?? true)))) {
                continue;
            }
            $assets = is_array($release['assets'] ?? null) ? $release['assets'] : [];
            $names = array_column($assets, 'name');
            $complete = array_diff(['release.tar.gz', 'release.manifest', 'release.sig'], $names) === [];
            if (base_path() === '/var/www/nexvary-cx' && (!$complete || !in_array('native-app-v1', $names, true))) {
                continue;
            }
            if ($complete) {
                $report['managedReleases'][] = $tag;
            }
            $releaseUrl = 'https://github.com/' . self::REPOSITORY . '/releases/';
            $report['releases'][] = ['version' => $tag, 'url' => $releaseUrl . 'tag/' . $tag, 'publishedAt' => $release['published_at']];
            if (!isset($report['available'])) {
                $report['available'] = $tag;
                $report['notes'] = mb_substr((string) ($release['body'] ?? ''), 0, 4000);
                foreach ($assets as $asset) {
                    $name = $asset['name'] ?? '';
                    if ($name === 'release.tar.gz') {
                        $report['downloadUrl'] = $releaseUrl . 'download/' . $tag . '/' . $name;
                        break;
                    }
                    if (is_string($name) && preg_match('/^nexvary-cx-[a-zA-Z0-9._-]+\.tar\.gz$/D', $name)) {
                        $report['downloadUrl'] = $releaseUrl . 'download/' . $tag . '/' . $name;
                        break;
                    }
                }
            }
        }

        return response()->json($report)->header('Cache-Control', 'private, no-store');
    }

    private function updateReport(string $channel): array
    {
        $revision = null;
        foreach ([
            base_path('.nexvary-version'), base_path('.git/HEAD'),
            ...(base_path() === '/var/www/nexvary-cx' ? ['/etc/nexvary/installed_revision'] : []),
        ] as $file) {
            $value = trim((string) @file_get_contents($file, false, null, 0, 160));
            if (preg_match('/^[0-9a-f]{40}$/D', $value)) {
                $revision = $value;
                break;
            }
        }

        return [
            'installed' => $revision,
            'channel' => $channel,
            'maintenance' => app()->isDownForMaintenance(),
            'stages' => [],
            'history' => [],
        ];
    }
}
