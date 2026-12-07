<?php

namespace App\Http\Middleware;

use App\Services\PBX\PbxMode;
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
            'browserRegistration' => (bool) config('nexvary.webrtc.browser_registration') && !PbxMode::fusionPbx(),
            'auth' => [
                'user' => $request->user()?->only(
                    'id', 'name', 'email', 'locale', 'timezone', 'mfa_enabled'
                ),
                'roles' => $request->user()?->getRoleNames(),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
            ],
            'locale' => app()->getLocale(),
        ];
    }
}
