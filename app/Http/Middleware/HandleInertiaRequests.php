<?php

namespace App\Http\Middleware;

use App\Http\Controllers\PBX\BrowserRegistrationController;
use App\Services\PBX\PbxMode;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $defaultLocale = config('app.locale') === 'ar' ? 'ar' : 'en';
        $supportedLocales = $defaultLocale === 'ar' ? ['ar', 'en'] : ['en', 'ar'];
        $locale = $request->user()?->locale ?? $request->getPreferredLanguage($supportedLocales) ?? $defaultLocale;
        app()->setLocale(in_array($locale, ['ar', 'en'], true) ? $locale : 'en');

        return [
            ...parent::share($request),
            'fusionPbx' => PbxMode::fusionPbx(),
            'managedOutbound' => \App\Services\PBX\ManagedFusionPbxGateway::outboundAvailable(),
            'managedGateways' => \App\Services\PBX\ManagedFusionPbxGateway::available(),
            'browserRegistration' => $request->user()?->tenant_id !== null
                && BrowserRegistrationController::configured() && !PbxMode::fusionPbx(),
            'auth' => [
                'user' => $request->user()?->only(
                    'id', 'name', 'email', 'locale', 'timezone', 'mfa_enabled'
                ),
                'roles' => $request->user()?->getRoleNames(),
                'testLoginMfaPaused' => fn () => $request->session()->has(\App\Services\TestLoginMfa::SESSION),
                'engineeringMfaUntil' => fn () => $request->session()->get(\App\Services\EngineeringMfaLease::SESSION),
                'systemOwner' => fn () => $request->user()?->isSystemOwner() ?? false,
                'managePlatformAdministrators' => fn () => $request->user()?->canManagePlatformAdministrators() ?? false,
                'tenantAssigned' => $request->user()?->tenant_id !== null,
                'organization' => function () use ($request) {
                    $user = $request->user();
                    if (!$user || !$user->hasAnyRole(['admin', 'superadmin'])) return null;
                    $id = TenantContext::selectedId($request);
                    $organizations = \App\Models\Tenant::where('status', 'active')->whereNull('deleted_at')
                        ->when(!$user->isPlatformAdministrator(), fn ($q) => $q->whereKey($id))
                        ->orderBy('name')->get(['id', 'name']);

                    return ['id' => $id, 'choices' => $organizations, 'switchable' => $user->isPlatformAdministrator()];
                },
                'tenantContext' => fn () => $request->user() && TenantContext::selectedId($request) !== null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
            ],
            'locale' => app()->getLocale(),
        ];
    }
}
