<?php

namespace App\Providers;

use App\Services\Install\Installation;
use App\Services\Mobile\ManagementScope;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\SipProfileService;
use App\Services\PBX\DeviceProvisionService;
use App\Services\PBX\DialplanRuleService;
use App\Services\PBX\ConfigValidationService;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\BlacklistService;
use App\Services\PBX\BusinessHoursService;
use App\Services\PBX\MohService;
use App\Services\PBX\IvrProvisioningService;
use App\Services\PBX\RingGroupProvisioningService;
use App\Services\PBX\PbxServiceMonitor;
use App\Http\Controllers\Provision\ProvisionController;
use App\Models\User;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(FreeSwitchService::class, fn() => FreeSwitchService::make());
        $this->app->bind(PbxServiceMonitor::class, fn () => new PbxServiceMonitor(FreeSwitchService::make(2.0, 2)));
        $this->app->bind(FusionPbxConfigService::class, fn() => FusionPbxConfigService::make());
        $this->app->bind(SipProfileService::class, fn() => SipProfileService::make());
        $this->app->bind(DeviceProvisionService::class, fn() => new DeviceProvisionService());
        $this->app->bind(DialplanRuleService::class, fn() => DialplanRuleService::make());
        $this->app->bind(ActiveCallService::class, fn() => new ActiveCallService(app(FreeSwitchService::class)));
        $this->app->bind(BlacklistService::class, fn() => new BlacklistService(app(FusionPbxConfigService::class), app(FreeSwitchService::class)));
        $this->app->bind(BusinessHoursService::class, fn() => new BusinessHoursService(app(FusionPbxConfigService::class), app(FreeSwitchService::class)));
        $this->app->bind(MohService::class, fn() => new MohService());
        $this->app->bind(IvrProvisioningService::class, fn() => new IvrProvisioningService(
            app(FusionPbxConfigService::class), app(FreeSwitchService::class), app(RingGroupProvisioningService::class),
        ));
        $this->app->bind(RingGroupProvisioningService::class, fn() => new RingGroupProvisioningService(app(FusionPbxConfigService::class), app(FreeSwitchService::class)));
        $this->app->bind(ProvisionController::class, fn() => new ProvisionController(app(DeviceProvisionService::class)));
    }

    public function boot(): void
    {
        Installation::load();
        // ConfigCacheCommand boots a second console application. Never export decrypted SMTP data into it.
        if (!$this->app->runningInConsole()) {
            \App\Services\Mail\ManagedSmtp::apply();
        } else {
            $this->app['events']->listen(\Illuminate\Console\Events\CommandStarting::class, static function ($event) {
                if (str_starts_with((string) $event->command, 'nexvary:')) {
                    \App\Services\Mail\ManagedSmtp::apply();
                }
            });
        }
        $this->app['events']->listen(\Illuminate\Queue\Events\JobProcessing::class, static function () {
            \App\Services\Mail\ManagedSmtp::apply();
        });
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(
            fn (User $user, string $token) => rtrim(config('app.url'), '/').route(
                'password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], absolute: false,
            ),
        );

        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $valid): bool {
            if (!$valid || !$token->tokenable instanceof User) {
                return false;
            }

            $user = $token->tokenable;
            if ($user->isPlatformAdministrator() && (!$user->mfa_enabled || blank($user->mfa_secret))) {
                return false;
            }
            $abilities = $token->abilities ?? [];
            if (in_array('mobile.pair', $abilities, true) && ! request()->routeIs('mobile.pair.exchange')) {
                return false;
            }
            if (in_array(ManagementScope::Console->ability(), $abilities, true)
                && $abilities !== ManagementScope::consoleAbilities($user)) {
                return false;
            }
            $management = ['mobile.admin', ...ManagementScope::abilities()];
            if (array_intersect($management, $abilities) && !$user->hasAnyRole(['admin', 'superadmin'])) {
                return false;
            }
            if (in_array(ManagementScope::Organizations->ability(), $abilities, true) && !$user->hasRole('superadmin')) {
                return false;
            }
            $tenantPbxManagement = array_intersect(ManagementScope::tenantPbxAbilities(), $abilities);
            $tenantBillingManagement = in_array(ManagementScope::Billing->ability(), $abilities, true);
            if (($tenantPbxManagement || $tenantBillingManagement || in_array(ManagementScope::Devices->ability(), $abilities, true)) && !$user->mfa_enabled) {
                return false;
            }
            if (($tenantPbxManagement || $tenantBillingManagement) && $user->tenant_id === null) {
                return false;
            }

            $generation = $user->tenantAccessGeneration();

            return $generation !== null && $generation === (int) $token->tenant_access_generation;
        });
    }
}
