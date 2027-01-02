<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\SmsConversation;
use App\Models\SmsMessage;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\Trunk;
use App\Models\User;
use App\Services\Mobile\ManagementScope;
use App\Services\Mobile\OwnerOrganization;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\PbxMode;
use App\Services\PBX\PbxServiceMonitor;
use App\Services\Telnyx\TelnyxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

/**
 * REST API for the NEXVARY CX Manager Android application.
 *
 * All routes are under /api/mobile/v1 and require:
 *   - Valid bearer token (sanctum)
 *   - 'mobile' ability on the token
 *
 * Privileged actions require their own explicit abilities and current authorization.
 *
 * The mobile client MUST NOT connect directly to FreeSWITCH ESL,
 * SSH, or any infrastructure port. All privileged operations go
 * through these endpoints which validate, authorize, and audit.
 */
class MobileController extends Controller
{
    public function __construct(private readonly FreeSwitchService $pbx, private readonly ActiveCallService $calls) {}

    // ── Server Status ─────────────────────────────────────────────────────────

    public function serverStatus(Request $request, PbxServiceMonitor $monitor): JsonResponse
    {
        $user = $request->user();
        $platform = $user->isPlatformAdministrator();
        $pbxHealth = PbxMode::fusionPbx() ? ['status' => 'managed'] : $this->pbx->healthCheck();

        $ram_percent = 0;
        $disk_percent = 0;
        $load_avg = null;
        if ($platform && PHP_OS_FAMILY !== 'Windows') {
            $memInfo = @file_get_contents('/proc/meminfo');
            if ($memInfo) {
                preg_match('/MemTotal:\s+(\d+)/', $memInfo, $mt);
                preg_match('/MemAvailable:\s+(\d+)/', $memInfo, $ma);
                if ($mt && $ma) {
                    $ram_percent = (int) round((1 - $ma[1] / $mt[1]) * 100);
                }
            }
            $la = sys_getloadavg();
            $load_avg = $la ? array_map(fn($v) => round($v, 2), $la) : null;
            $df = shell_exec('df -P / 2>/dev/null | tail -1');
            if ($df && preg_match('/(\d+)%/', $df, $m)) {
                $disk_percent = (int) $m[1];
            }
        }

        $dbOk = $monitor->databaseHealthy();
        $actor = $request->hasHeader('X-CX-Organization') ? (OwnerOrganization::scoped($request) ?? $user) : $user;
        $details = $request->query('include') === 'details' ? [
            'capabilities' => [
                'organization_management' => $platform
                    && $user->tokenHasExplicitAbility('mobile.organizations.manage'),
                'device_management' => $user->hasAnyRole(['admin', 'superadmin'])
                    && ($user->tokenHasExplicitAbility('mobile.devices.manage') || $user->tokenHasExplicitAbility('mobile.admin')),
                'management_organizations' => OwnerOrganization::choices($user),
                'extension_access' => $actor->tenant_id !== null && !PbxMode::fusionPbx(),
                'gateway_access' => $actor->tenant_id !== null && !PbxMode::fusionPbx()
                    && ($actor->tokenHasExplicitAbility('mobile.trunks.manage') || $actor->tokenHasExplicitAbility('mobile.admin')),
                'ring_group_management' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::RingGroups->ability()),
                'ivr_management' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::Ivr->ability()),
                'sip_profile_management' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::SipProfiles->ability()),
                'provisioning_management' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::Provisioning->ability()),
                'call_management' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::Calls->ability()),
                'recording_playback' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::Recordings->ability()),
                'fax_management' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::Fax->ability()),
                'queues_management' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::Queues->ability()),
                'voicemail_management' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::Voicemail->ability()),
                'call_flow_management' => !PbxMode::fusionPbx() && $actor->tenant_id !== null
                    && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->tokenHasExplicitAbility(ManagementScope::CallFlows->ability()),
                'billing_management' => $actor->tenant_id !== null && $actor->hasAnyRole(['admin', 'superadmin'])
                    && $actor->tokenHasExplicitAbility(ManagementScope::Billing->ability()),
                'sms_inbox' => $actor->tenant_id !== null,
                'crm_contacts' => $actor->tenant_id !== null,
                'owner_tools' => $user->isSystemOwner()
                    && $user->tokenHasExplicitAbility(ManagementScope::Console->ability())
                    && $user->tokenHasExplicitAbility(ManagementScope::OWNER_TOOLS),
                'server_operations' => $user->isSystemOwner(),
                'platform_administrators' => $user->canManagePlatformAdministrators(),
                'tenant_administration' => $actor->tenant_id !== null && $user->hasAnyRole(['admin', 'superadmin']),
                'native_pbx' => !PbxMode::fusionPbx(),
                'platform_diagnostics' => $platform,
            ],
            'monitoring' => $platform ? $monitor->latest() : [
                'mode' => PbxMode::fusionPbx() ? 'managed' : 'standalone',
                'services' => (object) [],
                'stale' => false,
            ],
        ] : [];

        return response()->json([
            'server' => [
                'ram_percent'  => $ram_percent,
                'disk_percent' => $disk_percent,
                'load_avg'     => $load_avg,
                'uptime'       => $platform && @file_get_contents('/proc/uptime')
                                      ? (int) explode(' ', (string) @file_get_contents('/proc/uptime'))[0]
                                      : null,
            ],
            'services' => [
                'postgresql'  => $dbOk ? 'up' : 'down',
                'freeswitch'  => $pbxHealth['status'] ?? 'unknown',
                'freeswitch_version' => $platform ? ($pbxHealth['version'] ?? null) : null,
            ],
            'pbx' => [
                'active_calls'  => $platform ? ($pbxHealth['active_calls'] ?? 0) : 0,
                'registrations' => $platform ? ($pbxHealth['registrations'] ?? 0) : 0,
            ],
            'checked_at' => now()->toIso8601String(),
            ...$details,
        ])->header('Cache-Control', 'private, no-store');
    }

    // ── Extensions ────────────────────────────────────────────────────────────

    public function extensions(Request $request): JsonResponse
    {
        $tenant = Tenant::where('status', 'active')->findOrFail($this->mobileTenantId($request));
        $domain = $tenant->sipDomain();
        $extensions = Extension::forTenant($tenant->id)->latest()->get([
            'id', 'number', 'description', 'enabled',
            'forward_enabled', 'forward_destination', 'follow_me_destinations',
        ]);
        $registered = collect($this->pbx->getRegistrations())
            ->map(FreeSwitchService::registrationIdentity(...))->filter()->flip();

        $result = $extensions->map(fn($e) => [
            'id'          => $e->id,
            'number'      => $e->number,
            'description' => $e->description,
            'enabled'     => $e->enabled,
            'forward_enabled' => $e->forward_enabled,
            'forward_destination' => $e->forward_destination,
            'follow_me_destinations' => $e->follow_me_destinations ?? [],
            'registered'  => $e->enabled && $registered->has($e->number.'@'.strtolower($domain))
                && $this->pbx->hasSofiaContact($e->number, $domain) === true,
        ]);

        $user = $request->user();
        $canManage = $user->hasAnyRole(['superadmin', 'admin'])
            && ($user->tokenHasExplicitAbility('mobile.extensions.manage') || $user->tokenHasExplicitAbility('mobile.admin'));

        return response()->json([
            'data' => $result,
            'total' => $result->count(),
            'can_manage' => $canManage,
            'can_manage_routing' => $canManage && config('nexvary.freeswitch.manage_tenant_xml'),
        ])->header('Cache-Control', 'private, no-store');
    }

    // ── Active Calls ──────────────────────────────────────────────────────────

    public function activeCalls(Request $request): JsonResponse
    {
        $calls = $this->calls->getCallsForTenant($this->mobileTenantId($request));
        return response()->json([
            'data'  => $calls,
            'total' => count($calls),
        ])->header('Cache-Control', 'private, no-store');
    }

    // ── Call History ──────────────────────────────────────────────────────────

    public function callHistory(Request $request): JsonResponse
    {
        $perPage = max(1, min($request->integer('per_page', 25), 100));
        $calls = CallRecord::forTenant($this->mobileTenantId($request))->latest('started_at')->orderBy('id')
            ->paginate($perPage, ['id', 'caller_id_number', 'destination_number',
                                  'direction', 'duration_seconds', 'hangup_cause', 'started_at']);

        return response()->json($calls)->header('Cache-Control', 'private, no-store');
    }

    // ── SMS Conversations ─────────────────────────────────────────────────────

    public function smsInbox(Request $request): JsonResponse
    {
        $perPage = max(1, min($request->integer('per_page', 25), 100));

        $conversations = SmsConversation::forTenant($this->mobileTenantId($request))->latest('last_message_at')->orderBy('id')
            ->paginate($perPage, ['id', 'did_number', 'contact_number', 'status', 'last_message_at']);

        return response()->json($conversations->toArray() + ['senders' => app(MobileSmsController::class)->senders($request)])->header('Cache-Control', 'private, no-store');
    }

    public function smsMessages(Request $request, string $conversation): JsonResponse
    {
        $thread = SmsConversation::forTenant($this->mobileTenantId($request))->findOrFail($conversation);
        $messages = $thread->messages()->latest()->limit(100)->get(
            ['id', 'direction', 'body', 'status', 'telnyx_message_id', 'sent_at', 'delivered_at']
        );

        return response()->json([
            'conversation' => $thread->only('id', 'did_number', 'contact_number', 'status'),
            'messages'     => $messages,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function mobileTenantId(Request $request): string
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId === null, 403);

        return $tenantId;
    }

    // ── Alerts ────────────────────────────────────────────────────────────────

    public function alerts(Request $request): JsonResponse
    {
        $alerts = [];
        $pbxHealth = $this->pbx->healthCheck();

        if (!($pbxHealth['connected'] ?? false)) {
            $alerts[] = ['severity' => 'critical', 'message' => 'FreeSWITCH is not responding', 'since' => now()->toIso8601String()];
        }

        $actor = $request->user();
        $openTickets = $actor->tenant_id === null
            ? 0
            : Ticket::forTenant($actor->tenant_id)->visibleTo($actor)->where('status', 'open')->count();
        if ($openTickets > 0) {
            $alerts[] = ['severity' => 'info', 'message' => "{$openTickets} open support ticket(s)", 'since' => null];
        }

        return response()->json(['data' => $alerts, 'total' => count($alerts)]);
    }

    // ── Device management ─────────────────────────────────────────────────────

    public function listDevices(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken()?->getKey();
        $devices = $request->user()->tokens()
            ->where('name', 'like', 'device-%')
            ->latest('created_at')->orderByDesc('id')
            ->get(['id', 'name', 'last_used_at', 'expires_at', 'created_at', 'abilities'])
            ->map(fn ($device) => [
                'id' => $device->id,
                'name' => $device->name,
                'label' => str_contains($device->name, ': ') ? Str::after($device->name, ': ') : $device->name,
                'current' => $device->id === $current,
                'renewable' => $device->expires_at?->isFuture()
                    && $device->expires_at->lt(now()->addDays(7))
                    && in_array(ManagementScope::Console->ability(), $device->abilities ?? [], true),
                'last_used_at' => $device->last_used_at,
                'expires_at' => $device->expires_at,
                'created_at' => $device->created_at,
            ]);

        return response()->json(['data' => $devices])->header('Cache-Control', 'no-store');
    }

    /** Browser only. Never accept a device bearer as its own renewal authority. */
    public function renewDevice(Request $request, int $tokenId): JsonResponse
    {
        $input = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'code' => ['required', 'string', 'max:30'],
        ]);
        $user = $request->user();
        abort_unless(parse_url(config('app.url'), PHP_URL_SCHEME) === 'https', 409);
        $expiry = DB::transaction(function () use ($request, $user, $tokenId, $input) {
            $current = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $generation = $current->tenantAccessGeneration();
            abort_unless($generation !== null && hash_equals($user->password, $current->password)
                && (int) $current->mfa_generation === $request->session()->get('mfa_generation', 0), 403);
            $token = $current->tokens()->whereKey($tokenId)->where('name', 'like', 'device-%')
                ->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            abort_unless($generation === (int) $token->tenant_access_generation
                && ManagementScope::matchesConsole($current, $token->abilities ?? []), 403);
            $until = now()->addDays(7);
            abort_if($token->expires_at->gte($until), 409);
            if (!\App\Services\AccountFactor::verify($current, $input['code'])) {
                throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
            }
            // Update only expiry. Retain the original device secret and exact grants.
            abort_unless($current->tokens()->whereKey($tokenId)->where('expires_at', '>', now())
                ->update(['expires_at' => $until]) === 1, 409);
            $this->auditManagementPairing($request, 'mobile.device_renewed');

            return $until;
        });

        return response()->json(['expires_at' => $expiry])->header('Cache-Control', 'no-store');
    }

    public function revokeDevice(Request $request, int $tokenId): JsonResponse
    {
        $deleted = DB::transaction(function () use ($request, $tokenId) {
            $deleted = $request->user()->tokens()->whereKey($tokenId)->where('name', 'like', 'device-%')->delete();
            if ($deleted) {
                app(\App\Services\Notifications\DeviceOutbox::class)->revokeInstallation($request->user(), $tokenId);
                $this->auditManagementPairing($request, 'mobile.device_revoked');
            }

            return $deleted;
        });

        if (!$deleted) {
            return response()->json(['error' => 'Device token not found'], 404);
        }

        return response()->json(['revoked' => true])->header('Cache-Control', 'no-store');
    }

    // ── Pairing flow ──────────────────────────────────────────────────────────

    /**
     * Step 1 (web UI): generate a short-lived pairing QR token.
     * Called from the web settings page — requires web session auth (not mobile token).
     * The token has only the 'mobile.pair' ability so it cannot access the API directly.
     */
    public static function generatePairingToken(\Illuminate\Http\Request $request): JsonResponse
    {
        $token = self::issueStandardPairingToken($request);

        return response()->json([
            'pairing_token' => $token->plainTextToken,
            'expires_at'    => $token->accessToken->expires_at->toIso8601String(),
            'server_url'    => config('app.url'),
            'api_version'   => 'v1',
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Render the web pairing page (Inertia).
     * Generates a fresh short-lived pairing token, encodes the QR payload as a
     * server-side SVG (via bacon/bacon-qr-code) and passes the base64 image to
     * the frontend so no external QR service ever receives the token.
     */
    public static function renderPairingPage(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $token = self::issueStandardPairingToken($request);
        $expiresAt = $token->accessToken->expires_at->toIso8601String();
        $payload   = json_encode([
            'pairing_token' => $token->plainTextToken,
            'server_url'    => config('app.url'),
        ], JSON_UNESCAPED_SLASHES);

        return inertia('Settings/MobilePairing', [
            'qr_data_uri' => self::pairingQr($payload),
            'payload' => $payload,
            'expires_at' => $expiresAt,
            'phone' => $request->user()->isSystemOwner() && !PbxMode::fusionPbx() ? [
                'current' => PhoneController::organization(), 'fixed' => filled(config('nexvary.phone_tenant')),
                'options' => Tenant::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            ] : null,
            'console_scopes' => array_map(fn (ManagementScope $scope) => $scope->value, ManagementScope::consoleScopes($request->user())),
            'can_pair_fax' => $request->user()->tenant_id !== null && !PbxMode::fusionPbx(),
            'can_pair_queues' => $request->user()->tenant_id !== null && !PbxMode::fusionPbx(),
            'can_pair_voicemail' => $request->user()->tenant_id !== null && !PbxMode::fusionPbx(),
            'can_pair_call_flows' => $request->user()->tenant_id !== null && !PbxMode::fusionPbx(),
            'can_pair_sms' => $request->user()->tenant_id !== null,
            'can_pair_billing' => $request->user()->tenant_id !== null,
            'can_pair_organizations' => $request->user()->isPlatformAdministrator(),
            'can_pair_ring_groups' => $request->user()->tenant_id !== null && !PbxMode::fusionPbx(),
            'can_pair_ivr' => $request->user()->tenant_id !== null && !PbxMode::fusionPbx(),
            'can_pair_pbx_provisioning' => $request->user()->tenant_id !== null && !PbxMode::fusionPbx(),
        ])->toResponse($request)->header('Cache-Control', 'no-store');
    }

    private static function issueStandardPairingToken(Request $request): NewAccessToken
    {
        return DB::transaction(function () use ($request) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->getKey());
            abort_unless((int) $user->mfa_generation === $request->session()->get('mfa_generation', 0), 403);

            $user->tokens()->where('name', 'like', 'pairing-%')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '<=', now()))
                ->delete();

            return $user->createToken('pairing-'.now()->timestamp, ['mobile.pair'], now()->addMinutes(10));
        });
    }

    public function generateExtensionPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Extensions);
    }

    public function generateTrunkPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Trunks);
    }

    public function generateOrganizationPairingToken(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);

        return $this->generateManagementPairingToken($request, ManagementScope::Organizations);
    }

    public function generateDeviceManagementPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Devices);
    }

    public function generateRingGroupPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::RingGroups);
    }

    public function generateIvrPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Ivr);
    }

    public function generateSipProfilePairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::SipProfiles);
    }

    public function generateProvisioningPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Provisioning);
    }

    public function generateCallManagementPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Calls);
    }

    public function generateRecordingPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Recordings);
    }

    public function generateFaxPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Fax);
    }

    public function generateQueuesPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Queues);
    }

    public function generateVoicemailPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Voicemail);
    }

    public function generateCallFlowPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::CallFlows);
    }

    public function generateSmsPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Sms);
    }

    public function generateBillingPairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Billing);
    }

    public function generateConsolePairingToken(Request $request): JsonResponse
    {
        return $this->generateManagementPairingToken($request, ManagementScope::Console);
    }

    private function generateManagementPairingToken(Request $request, ManagementScope $scope): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->mfa_enabled && filled($user->mfa_secret), 403, __('messages.mobile_pair_mfa_required'));
        abort_unless(parse_url(config('app.url'), PHP_URL_SCHEME) === 'https', 409, __('messages.mobile_pair_https_required'));

        // A verified browser session and password authorize one combined enrollment.
        $combined = $scope === ManagementScope::Console;
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'duration_hours' => $combined ? ['sometimes', 'integer', 'in:1,24,168,720'] : ['prohibited'],
            'code' => $combined ? ['nullable', 'string', 'max:30'] : ['required', 'string', 'max:30'],
        ]);
        if (!$combined && !\App\Services\AccountFactor::verify($user, $validated['code'])) {
            throw ValidationException::withMessages(['code' => __('auth.mfa_invalid')]);
        }
        abort_unless((int) $user->mfa_generation === $request->session()->get('mfa_generation', 0), 403);

        $expiresAt = now()->addMinutes(5);
        $token = DB::transaction(function () use ($request, $user, $expiresAt, $scope, $validated) {
            $current = User::query()->lockForUpdate()->findOrFail($user->getKey());
            abort_unless($this->canManagePairing($current, $scope)
                && (int) $current->mfa_generation === (int) $user->mfa_generation
                && hash_equals($current->password, $user->password), 403);
            $grants = ['mobile.pair', $scope->pairingAbility()];
            if ($scope === ManagementScope::Console) {
                $binding = ManagementScope::consoleBinding($current);
                abort_unless(hash_equals($binding, ManagementScope::consoleBinding($user)), 403);
                $grants[] = $binding;
                $grants[] = 'mobile.duration.'.(int) ($validated['duration_hours'] ?? 1);
                $current->tokens()->where('name', 'pairing-console')->delete();
            }
            $token = $current->createToken('pairing-'.$scope->value, $grants, $expiresAt);
            $this->auditManagementPairing($request, 'mobile.'.$scope->value.'.pairing_issued');

            return $token;
        });
        $payload = json_encode([
            'pairing_token' => $token->plainTextToken,
            'server_url' => config('app.url'),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return response()->json([
            'qr_data_uri' => self::pairingQr($payload),
            'payload' => $payload,
            'expires_at' => $expiresAt->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }

    private static function pairingQr(string $payload): ?string
    {
        try {
            $renderer = new \BaconQrCode\Renderer\ImageRenderer(
                new \BaconQrCode\Renderer\RendererStyle\RendererStyle(280),
                new \BaconQrCode\Renderer\Image\SvgImageBackEnd(),
            );

            return 'data:image/svg+xml;base64,' . base64_encode(
                (new \BaconQrCode\Writer($renderer))->writeString($payload)
            );
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Step 2 (Android app): exchange a one-time pairing token for a durable device token.
     * Requires a valid bearer token with 'mobile.pair' ability.
     * The pairing token is immediately revoked after exchange (single-use).
     */
    public function exchangePairingToken(Request $request): JsonResponse
    {
        $request->validate([
            'device_name' => ['required', 'string', 'max:100', 'regex:/\A[^\p{Cc}]+\z/u'],
            'device_id'   => ['required', 'string', 'max:200'],
        ]);

        $user = $request->user();
        $pairing = $user->currentAccessToken();
        $scope = collect(ManagementScope::cases())
            ->first(fn (ManagementScope $candidate) => in_array($candidate->pairingAbility(), $pairing->abilities, true));
        $elevated = $scope !== null;
        $hours = 1;
        if ($scope === ManagementScope::Console) {
            foreach ([24, 168, 720] as $duration) {
                if (in_array('mobile.duration.'.$duration, $pairing->abilities, true)) {
                    $hours = $duration;
                }
            }
        }
        $expiresAt = $elevated ? now()->addHours($hours) : now()->addSeconds(30 * 86400);
        $deviceToken = DB::transaction(function () use ($request, $user, $pairing, $scope, $elevated, $expiresAt) {
            $current = User::query()->lockForUpdate()->findOrFail($user->getKey());
            abort_if($elevated && !$this->canManagePairing($current, $scope), 403);
            if ($scope === ManagementScope::Console) {
                abort_unless(in_array(ManagementScope::consoleBinding($current), $pairing->abilities, true), 403);
            }
            $consumed = $current->tokens()->whereKey($pairing->getKey())
                ->where('expires_at', '>', now())->delete();
            abort_unless($consumed === 1, 401);

            $abilities = match ($scope) {
                null => ['mobile'],
                ManagementScope::Console => ManagementScope::consoleAbilities($current),
                default => ['mobile', $scope->ability()],
            };

            $deviceToken = $current->createToken(
                'device-' . substr(md5($request->input('device_id')), 0, 8) . ': ' . Str::squish($request->input('device_name')),
                $abilities,
                $expiresAt,
            );
            if ($scope !== null) {
                $this->auditManagementPairing($request, 'mobile.'.$scope->value.'.device_enrolled');
            }

            return $deviceToken;
        });

        return response()->json([
            'token' => $deviceToken->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'server_url' => config('app.url'),
            'api_version' => 'v1',
        ])->header('Cache-Control', 'no-store');
    }

    private function canManagePairing(User $user, ManagementScope $scope): bool
    {
        if (!$user->mfa_enabled || !$user->hasAnyRole(['admin', 'superadmin'])) {
            return false;
        }

        if ($scope->requiresTenantPbx()) {
            return $user->tenant_id !== null && !PbxMode::fusionPbx();
        }

        return match ($scope) {
            ManagementScope::Console => ManagementScope::consoleScopes($user) !== [],
            ManagementScope::Organizations => $user->isPlatformAdministrator(),
            ManagementScope::Sms, ManagementScope::Billing => $user->tenant_id !== null,
            default => true,
        };
    }

    private function auditManagementPairing(Request $request, string $action): void
    {
        DB::table('audit_logs')->insert([
            'tenant_id' => $request->user()->tenant_id,
            'id' => Str::uuid(),
            'user_id' => $request->user()->getKey(),
            'action' => $action,
            'new_values' => json_encode(['tenant_id' => $request->user()->tenant_id], JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
