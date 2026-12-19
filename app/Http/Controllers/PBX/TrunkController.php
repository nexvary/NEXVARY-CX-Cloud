<?php

namespace App\Http\Controllers\PBX;

use App\Data\SipProviderPresets;
use App\Http\Controllers\Controller;
use App\Models\CallRecord;
use App\Models\Trunk;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\ManagedFusionPbxGateway;
use App\Services\PBX\PbxMode;
use App\Services\PBX\TrunkLifecycleService;
use App\Support\TenantContext;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TrunkController extends Controller
{
    private const PASSWORD_RULES = ['nullable', 'string', 'max:1024', 'regex:/\A(?!.*\$\$\{)[^\p{Cc}]*\z/u'];

    public function __construct(
        private readonly FreeSwitchService $pbx,
        private readonly FusionPbxConfigService $config,
        private readonly TrunkLifecycleService $lifecycle,
        private readonly ManagedFusionPbxGateway $managed,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('PBX/Trunks/Index', [
            'trunks' => Trunk::forTenant($this->tenantId($request))->latest()->paginate(25),
        ]);
    }

    public function mobileIndex(Request $request): JsonResponse
    {
        return response()->json(Trunk::forTenant($this->tenantId($request))->latest()->paginate(25, [
            'id', 'name', 'enabled', 'auth_mode', 'sip_host', 'sip_port', 'transport',
            'proxy', 'username', 'realm', 'caller_id_name', 'caller_id_number',
            'caller_id_in_from', 'register',
        ]));
    }

    public function create(Request $request): Response
    {
        $this->tenantId($request);

        $preset = $request->query('preset');
        $initialPreset = is_string($preset) ? SipProviderPresets::get($preset) : null;

        return Inertia::render('PBX/Trunks/Form', [
            'initialPresetKey' => $initialPreset['key'] ?? null,
            'presets' => SipProviderPresets::all(),
        ]);
    }

    public function store(Request $request): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $tenantId = $this->tenantId($request);

        $selection = $request->validate([
            'preset_key' => ['nullable', Rule::in(SipProviderPresets::keys())],
            'auth_mode' => ['required', Rule::in(['credential', 'ip_acl'])],
            'space_name' => ['nullable', 'string', 'max:63', 'regex:/\A[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\z/'],
        ]);
        $presetKey = $selection['preset_key'] ?? null;
        $preset = $presetKey ? SipProviderPresets::get($presetKey) : null;
        if ($preset && !in_array($selection['auth_mode'], $preset['auth_modes'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['auth_mode' => __('validation.in', ['attribute' => 'auth mode'])]);
        }
        if ($preset) {
            $defaults = array_intersect_key($preset['defaults'][$selection['auth_mode']] ?? [], array_flip([
                'sip_host', 'sip_port', 'transport', 'realm', 'proxy', 'register', 'caller_id_in_from',
            ]));
            $request->mergeIfMissing($defaults);
        }
        if (isset($selection['space_name'])) {
            if ($presetKey !== 'signalwire') {
                throw \Illuminate\Validation\ValidationException::withMessages(['space_name' => __('validation.prohibited', ['attribute' => 'space name'])]);
            }
            $hostname = $selection['space_name'].'.sip.signalwire.com';
            $request->merge(['sip_host' => $hostname, 'realm' => $hostname]);
        }
        $validated = $request->validate([
            'name' => [
                'required', 'string',
                Rule::unique('trunks', 'name')->where('tenant_id', $tenantId),
            ],
            'preset_key'        => ['nullable', 'string', 'in:' . implode(',', SipProviderPresets::keys())],
            'auth_mode'         => ['required', 'string', 'in:credential,ip_acl'],
            'sip_host'          => ['required', 'string', 'max:253'],
            'sip_port'          => ['integer', 'min:1', 'max:65535'],
            'transport'         => ['string', 'in:udp,tcp,tls'],
            'proxy'             => ['nullable', 'string', 'max:253'],
            'username'          => ['nullable', 'string', 'max:200', 'required_if:auth_mode,credential'],
            'realm'             => ['nullable', 'string', 'max:253'],
            'caller_id_name'    => ['nullable', 'string', 'max:60'],
            'caller_id_number'  => ['nullable', 'string', 'max:30'],
            'caller_id_in_from' => ['boolean'],
            'register'          => ['boolean'],
            'sip_password'      => self::PASSWORD_RULES,
        ]);

        if ($preset) {
            $validated['preset_version'] = $preset['version'];
        }

        // New gateways are saved disabled until explicitly activated (security default)
        $validated['enabled'] = false;

        $password = $validated['sip_password'] ?? '';
        unset($validated['sip_password']);
        $trunk = new Trunk(['tenant_id' => $tenantId] + $validated);
        if ($password !== '') {
            $trunk->sip_secret = $password;
        }
        if (PbxMode::fusionPbx()) {
            DB::transaction(function () use ($trunk): void {
                $trunk->saveOrFail();
                $this->managed->publish($trunk);
            });
        } else {
            $trunk->saveOrFail();
        }

        if ($request->routeIs('mobile.trunks.*')) {
            return response()->json(['id' => $trunk->id], 201);
        }

        return redirect()->route('pbx.trunks.index')
                         ->with('success', __('messages.trunk_created'));
    }

    public function show(Request $request, Trunk $trunk, ActiveCallService $calls): Response
    {
        if ($trunk->tenant_id !== null || !$request->user()->isPlatformAdministrator()) {
            $this->tenantId($request, $trunk);
        }

        $summary = [
            'trunk' => $trunk->only('id', 'name', 'enabled', 'sip_host', 'sip_port'),
            'state' => null,
            'reachability' => null,
            'health' => null,
            'metrics' => null,
        ];
        if ($trunk->tenant_id === null) {
            return Inertia::render('PBX/Trunks/Show', $summary);
        }

        $end = now();
        $start = $end->copy()->subDay();
        $records = CallRecord::forTenant($trunk->tenant_id)
            ->where('trunk_id', $trunk->id)
            ->where('ended_at', '>=', $start)->where('ended_at', '<', $end);
        $totals = (clone $records)->selectRaw(
            'COUNT(*) AS calls, COUNT(answered_at) AS answered, MAX(answered_at) AS last_answered,
             COALESCE(SUM(billable_seconds), 0) AS billable_seconds, SUM(caller_leg_media_packets) AS caller_leg_media_packets,
             COUNT(caller_leg_mos) AS caller_leg_mos_samples, AVG(caller_leg_mos) AS caller_leg_mos'
        )->firstOrFail();
        $failureCauses = ['NORMAL_TEMPORARY_FAILURE', 'DESTINATION_OUT_OF_ORDER', 'NETWORK_OUT_OF_ORDER',
            'RECOVERY_ON_TIMER_EXPIRE', 'SERVICE_UNAVAILABLE', 'GATEWAY_DOWN', 'INVALID_GATEWAY'];
        $failures = (clone $records)->whereNull('answered_at')->whereIn('hangup_cause', $failureCauses);
        $lastFailure = (clone $failures)->orderByDesc('ended_at')->orderByDesc('id')->first(['ended_at', 'hangup_cause']);
        $charges = $records->join('call_charges', 'call_charges.call_record_id', '=', 'call_records.id')
            ->join('billing_accounts', 'billing_accounts.id', '=', 'call_charges.billing_account_id')
            ->where('billing_accounts.tenant_id', $trunk->tenant_id)
            ->selectRaw('call_charges.currency, CAST(SUM(call_charges.amount) AS VARCHAR) AS amount')
            ->groupBy('call_charges.currency')->orderBy('call_charges.currency')->get();
        $observation = $trunk->enabled ? $this->gatewayStatus($trunk) : false;

        $summary['state'] = $observation === false ? null : $this->parseGatewayStatus($observation);
        $summary['reachability'] = $this->parseGatewayReachability($observation);
        $summary['health'] = match (true) {
            !$trunk->enabled => 'disconnected',
            in_array($summary['state'], ['FAILED', 'FAIL_WAIT', 'TIMEOUT', 'MISSING'], true) => 'failed',
            in_array($summary['state'], ['TRYING', 'REGISTER'], true) => 'reconnecting',
            $summary['reachability'] === 'DOWN' && $summary['state'] === 'REGED' => 'degraded',
            $summary['reachability'] === 'DOWN' => 'disconnected',
            $summary['reachability'] === 'UP' && (!$trunk->register || $summary['state'] === 'REGED') => 'connected',
            $summary['reachability'] === 'UP' => 'degraded',
            in_array($summary['state'], ['UNREGED', 'UNREG', 'UNREGISTER'], true) => 'disconnected',
            default => 'unavailable',
        };
        $summary['metrics'] = [
            'from' => $start->toISOString(), 'until' => $end->toISOString(),
            'calls' => (int) $totals->calls,
            'answered' => (int) $totals->answered,
            'last_answered' => $totals->last_answered === null ? null : \Illuminate\Support\Carbon::parse($totals->last_answered)->toISOString(),
            'failed' => $failures->count(),
            'last_failure' => $lastFailure === null ? null : [
                'cause' => $lastFailure->hangup_cause, 'at' => $lastFailure->ended_at->toISOString(),
            ],
            'billable_seconds' => (int) $totals->billable_seconds,
            'charges' => $charges,
            'switch_counters' => $this->parseGatewayCounters($observation),
            'last_connection_observed_at' => $trunk->last_connection_observed_at?->toISOString(),
            'caller_leg_media' => $totals->caller_leg_media_packets === null ? null : [
                'packets' => (int) $totals->caller_leg_media_packets,
                'mos_samples' => (int) $totals->caller_leg_mos_samples,
                'mos' => $totals->caller_leg_mos === null ? null : round((float) $totals->caller_leg_mos, 2),
            ],
            'active_outbound' => PbxMode::fusionPbx() || $observation === false || in_array($summary['state'], ['MISSING', 'UNKNOWN'], true)
                ? null : $calls->readOutboundGatewayCallCount($trunk->tenant_id, $trunk->id),
        ];

        return Inertia::render('PBX/Trunks/Show', $summary);
    }

    public function edit(Request $request, Trunk $trunk): Response
    {
        $this->tenantId($request, $trunk);

        return Inertia::render('PBX/Trunks/Form', [
            'trunk'   => $trunk,
            'presets' => SipProviderPresets::all(),
        ]);
    }

    public function update(Request $request, Trunk $trunk): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $tenantId = $this->tenantId($request, $trunk);

        $validated = $request->validate([
            'name'              => ['required', 'string',
                Rule::unique('trunks', 'name')->where('tenant_id', $tenantId)->ignore($trunk->id),
            ],
            'auth_mode'         => ['required', 'string', 'in:credential,ip_acl'],
            'sip_host'          => ['required', 'string', 'max:253'],
            'sip_port'          => ['integer', 'min:1', 'max:65535'],
            'transport'         => ['string', 'in:udp,tcp,tls'],
            'proxy'             => ['nullable', 'string', 'max:253'],
            'username'          => ['nullable', 'string', 'max:200', 'required_if:auth_mode,credential'],
            'realm'             => ['nullable', 'string', 'max:253'],
            'caller_id_name'    => ['nullable', 'string', 'max:60'],
            'caller_id_number'  => ['nullable', 'string', 'max:30'],
            'caller_id_in_from' => ['boolean'],
            'register'          => ['boolean'],
            'enabled'           => ['boolean'],
            'sip_password'      => self::PASSWORD_RULES,
        ]);

        $password = $validated['sip_password'] ?? '';
        unset($validated['sip_password']);

        $this->lifecycle->update($trunk, $validated, $password);

        if ($request->routeIs('mobile.trunks.*')) {
            return response()->json(['id' => $trunk->id], 200);
        }

        return redirect()->route('pbx.trunks.index')
                         ->with('success', __('messages.trunk_updated'));
    }

    public function destroy(Request $request, Trunk $trunk): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $this->tenantId($request, $trunk);

        $this->lifecycle->delete($trunk);

        if ($request->expectsJson() || $request->routeIs('mobile.trunks.*')) {
            return response()->json(['id' => $trunk->id], 200);
        }

        return redirect()->route('pbx.trunks.index')
                         ->with('success', __('messages.trunk_deleted'));
    }

    public function reload(Request $request, Trunk $trunk): JsonResponse
    {
        $this->tenantId($request, $trunk);

        $result = $this->lifecycle->reconnect($trunk);
        if (!$result['enabled']) {
            return response()->json(['ok' => false, 'acknowledged' => false, 'status' => 'DISABLED'], 409);
        }

        $observed = $result['observed'];
        $status = $observed === false ? 'UNAVAILABLE' : $this->parseGatewayStatus($observed);
        $reachability = $this->parseGatewayReachability($observed);
        $ok = $result['acknowledged'] && !in_array($status, ['UNAVAILABLE', 'UNKNOWN', 'MISSING'], true);

        return response()->json([
            'ok' => $ok,
            'acknowledged' => $result['acknowledged'],
            'status' => $status,
            'reachability' => $reachability,
        ], $ok ? 200 : 503);
    }

    public function health(Request $request, Trunk $trunk): JsonResponse
    {
        $this->tenantId($request, $trunk);

        if ($request->routeIs('mobile.trunks.*') && !$trunk->enabled) {
            return response()->json(['status' => 'DISABLED']);
        }
        $status = $this->gatewayStatus($trunk);
        $result = ['status' => $this->parseGatewayStatus($status ?: '')];

        return response()->json($request->routeIs('mobile.trunks.*')
            ? $result
            : $result + ['reachability' => $this->parseGatewayReachability($status)]);
    }

    /**
     * Enable a gateway and register it with the SIP provider.
     *
     * Three-state model: configured (config file on disk) → enabled (DB flag) → registered (ESL state).
     * A failed activation restores the prior configuration and saved state.
     */
    public function activate(Request $request, Trunk $trunk): JsonResponse
    {
        $this->tenantId($request, $trunk);

        try {
            $this->lifecycle->update($trunk, ['enabled' => true], $request->validate([
                'sip_password' => self::PASSWORD_RULES,
            ])['sip_password'] ?? null, forceApply: true);
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 503) {
                throw $e;
            }

            return response()->json([
                'ok' => false,
                'configured' => PbxMode::fusionPbx() ? (bool) $trunk->fresh()->enabled : $this->config->snapshotTrunkConfig($trunk) !== null,
                'enabled' => $trunk->fresh()->enabled,
                'status' => 'ESL_ERROR',
                'message' => 'FreeSWITCH did not apply the gateway. Configuration rolled back.',
            ], 503);
        }

        // Query live registration state; the gateway may still be TRYING at this point
        $raw    = $this->gatewayStatus($trunk) ?: '';
        $status = $this->parseGatewayStatus($raw);

        return response()->json([
            'ok'         => true,
            'configured' => true,
            'enabled'    => true,
            'status'     => $status,
        ] + ($request->routeIs('mobile.trunks.*') ? [] : [
            'reachability' => $this->parseGatewayReachability($raw),
        ]));
    }

    /**
     * Disable a gateway: kill the registration, remove the config file, mark disabled.
     *
     * Proceeds even if ESL is unreachable: the config file is removed so the gateway
     * cannot re-register on the next FreeSWITCH restart.
     */
    public function deactivate(Request $request, Trunk $trunk): JsonResponse
    {
        $this->tenantId($request, $trunk);

        $killed = $this->lifecycle->update($trunk, ['enabled' => false], allowOfflineDisable: true);

        return response()->json([
            'ok'         => true,
            'configured' => false,
            'enabled'    => false,
            'status'     => 'DISABLED',
            'esl_killgw' => $killed,
        ]);
    }

    private function tenantId(Request $request, ?Trunk $trunk = null): string
    {
        $tenantId = TenantContext::id($request, 'Gateway configuration requires a tenant context.', allowPlatform: !$request->routeIs('mobile.trunks.*'));
        abort_if($trunk !== null && $trunk->tenant_id !== $tenantId, 404);

        return $tenantId;
    }

    private function gatewayStatus(Trunk $trunk): string|false
    {
        return PbxMode::fusionPbx() ? $this->managed->status($trunk)
            : $this->pbx->api('sofia status gateway nexvary-'.$trunk->id);
    }

    /** Extract the state token from a "sofia status gateway" response. */
    private function parseGatewayReachability(string|false $raw): ?string
    {
        return $raw !== false && preg_match('/^Status[ \t]+(UP|DOWN)[ \t]*\r?$/m', $raw, $matches)
            ? $matches[1]
            : null;
    }

    private function parseGatewayCounters(string|false $raw): ?array
    {
        if ($raw === false) {
            return null;
        }

        $counters = [];
        foreach (['CallsIN' => 'inbound', 'CallsOUT' => 'outbound',
            'FailedCallsIN' => 'failed_inbound', 'FailedCallsOUT' => 'failed_outbound'] as $field => $key) {
            if (!preg_match('/^'.$field.'[ \t]+([0-9]{1,10})[ \t]*\r?$/m', $raw, $matches)) {
                return null;
            }
            $counters[$key] = (int) $matches[1];
        }

        return $counters;
    }

    private function parseGatewayStatus(string $raw): string
    {
        if (str_contains(strtolower($raw), 'invalid gateway') || str_contains(strtolower($raw), 'no such gateway')) {
            return 'MISSING';
        }

        $states = ['REGED', 'NOREG', 'TRYING', 'REGISTER', 'FAILED', 'FAIL_WAIT', 'TIMEOUT', 'UNREGED', 'UNREG', 'UNREGISTER'];
        if (preg_match('/^State[ \t]+([A-Z_]+)[ \t]*\r?$/im', $raw, $matches)) {
            $raw = $matches[1];
        }

        $status = strtoupper(trim($raw));

        return in_array($status, $states, true) ? $status : 'UNKNOWN';
    }

    /**
     * Return all built-in provider presets for the frontend picker.
     * This endpoint requires no specific provider knowledge on the client side.
     */
    public function presets(): JsonResponse
    {
        return response()->json(SipProviderPresets::all());
    }
}
