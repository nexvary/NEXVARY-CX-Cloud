<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CallFreeze;
use App\Services\PBX\CallFreezeService;
use App\Services\PBX\OutboundAdmission;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class CallFreezeController extends Controller
{
    public function __construct(private readonly CallFreezeService $freezes) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $freezes = $this->freezes->managedFreezes($actor)
            ->with(['tenant:id,name', 'trunk:id,name,sip_host', 'activatedByUser:id,name', 'deactivatedByUser:id,name'])
            ->latest('activated_at');
        $tenants = $this->freezes->managedTenants($actor);
        $denialPrefix = OutboundAdmission::DENIAL_ACTION_PREFIX;
        $denials = DB::table('audit_logs')
            ->join('tenants', 'tenants.id', '=', 'audit_logs.tenant_id')
            ->whereIn('audit_logs.tenant_id', (clone $tenants)->select('id'))
            ->whereIn('audit_logs.action', array_map(fn (string $reason) => $denialPrefix.$reason, OutboundAdmission::DENIAL_REASONS))
            ->orderByDesc('audit_logs.created_at')->orderByDesc('audit_logs.id')->limit(20)
            ->get(['audit_logs.id', 'audit_logs.action', 'audit_logs.created_at', 'tenants.name as organization'])
            ->map(fn ($event) => [
                'id' => $event->id,
                'reason' => substr($event->action, strlen($denialPrefix)),
                'organization' => $event->organization,
                'created_at' => Carbon::parse($event->created_at)->toIso8601String(),
            ]);

        return Inertia::render('Admin/CallFreeze', [
            'active_freezes' => (clone $freezes)->actionable()->get(),
            'history'        => $freezes->paginate(20),
            'tenants'        => $tenants->orderBy('name')->get(['id', 'name']),
            'policy_alerts'  => $denials,
            'trunks'         => $this->freezes->managedGateways($actor)->enabled()->get(['id', 'name', 'sip_host', 'tenant_id']),
            'requires_mfa'   => $actor->mfa_enabled,
        ]);
    }

    public function activateTenant(Request $request): RedirectResponse|Response
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'uuid'],
            'reason'    => ['required', 'string', 'max:500'],
        ]);

        $freeze = $this->freezes->activateTenantFreeze($request->user(), $data['tenant_id'], $data['reason']);

        $this->auditFreeze($request, 'freeze.tenant.activated', $freeze);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return back()->with('success', __('call_freeze.activated'));
    }

    public function activateGateway(Request $request): RedirectResponse|Response
    {
        $data = $request->validate([
            'trunk_id' => ['required', 'uuid'],
            'reason'   => ['required', 'string', 'max:500'],
        ]);

        $freeze = $this->freezes->activateGatewayFreeze($request->user(), $data['trunk_id'], $data['reason']);

        $this->auditFreeze($request, 'freeze.gateway.activated', $freeze);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return back()->with('success', __('call_freeze.activated'));
    }

    public function deactivate(Request $request, string $freeze): \Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        $this->freezes->managedFreezes($user)->actionable()->findOrFail($freeze);

        // MFA users must supply a fresh TOTP code to lift a freeze.
        // Users without MFA enrolled proceed without a code.
        if ($user->mfa_enabled) {
            $request->validate([
                'code' => ['required', 'digits:6'],
            ]);

            $secret = \Illuminate\Support\Facades\Crypt::decryptString($user->mfa_secret);
            $valid  = (new \PragmaRX\Google2FA\Google2FA)->verifyKey($secret, $request->input('code'));

            if (! $valid) {
                return back()->withErrors(['code' => __('auth.mfa_invalid')]);
            }
        }

        $record = $this->freezes->deactivate($user, $freeze);
        $this->auditFreeze($request, 'freeze.deactivated', $record);

        return back()->with('success', __('call_freeze.deactivated'));
    }

    private function auditFreeze(Request $request, string $action, CallFreeze $freeze): void
    {
        DB::table('audit_logs')->insert([
            'tenant_id'  => $freeze->tenant_id,
            'id'         => Str::uuid(),
            'user_id'    => $request->user()->id,
            'action'     => $action,
            'model_type' => CallFreeze::class,
            'model_id'   => $freeze->id,
            'new_values' => json_encode($freeze->only('tenant_id', 'trunk_id', 'active'), JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
