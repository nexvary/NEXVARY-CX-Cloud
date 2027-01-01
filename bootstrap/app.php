<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureInstalled;
use App\Jobs\RecordQueueHeartbeat;
use App\Services\Mail\NotificationQueue;
use App\Services\PBX\PbxMode;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule) {
        if (NotificationQueue::managed()) {
            $schedule->job(new RecordQueueHeartbeat, connection: NotificationQueue::MANAGED)->everyMinute();
        } elseif (!PbxMode::fusionPbx()) {
            $schedule->job(new RecordQueueHeartbeat, connection: 'redis')->everyMinute();
        }
        $schedule->command('nexvary:pbx:sample-health')->everyMinute();
        if (PbxMode::fusionPbx()) {
            $schedule->command('nexvary:pbx:retry-managed-cdr')->everyMinute()->withoutOverlapping(3);
        }
        $schedule->call(static function () {
            app(\App\Services\Mail\PbxHealthNotifications::class)->dispatch(app(\App\Services\PBX\PbxServiceMonitor::class));
        })->name('nexvary:pbx:health-email')->everyMinute();
        $schedule->command('nexvary:pbx:dispatch-fraud-alerts')->everyMinute()->withoutOverlapping(10);
        $schedule->command('nexvary:pbx:recover-extension')->everyMinute()->withoutOverlapping(5);
        $schedule->command('nexvary:pbx:recover-sip-profile')->everyMinute()->withoutOverlapping(5);
        $schedule->command('nexvary:pbx:recover-call-flows')->everyMinute()->withoutOverlapping(5);
        $schedule->command('nexvary:pbx:recover-tenants')->everyMinute()->withoutOverlapping(5);
        $schedule->command('nexvary:pbx:seal-recordings')->everyMinute()->withoutOverlapping(30);
        $schedule->command('nexvary:pbx:purge-recordings')->hourly()->withoutOverlapping(30);
        $schedule->command('nexvary:voice-ai:purge-content')->hourly()->withoutOverlapping(30);
        $schedule->command('nexvary:audit:prune-details')->hourly()->withoutOverlapping(30);
        if (app()->environment('testing', 'local') && config('nexvary.invoice_lab_port') !== null) {
            $schedule->call(static function () {
                $port = filter_var(config('nexvary.invoice_lab_port'), FILTER_VALIDATE_INT);
                app(\App\Services\Billing\InvoiceMail::class)->dispatchDue($port ?: 0);
            })->name('nexvary:billing:invoice-lab-due')->everyMinute()->withoutOverlapping(10);
        }
        if (app()->environment('testing', 'local') && config('nexvary.subscription_lab')) {
            $schedule->call(static function () {
                $scope = explode('/', config('nexvary.subscription_lab'));
                abort_unless(count($scope) === 2 && \Illuminate\Support\Str::isUuid($scope[0])
                    && \Illuminate\Support\Str::isUuid($scope[1]), 422);
                $zone = \App\Models\Tenant::findOrFail($scope[0])->timezone;
                $period = now($zone)->startOfMonth()->subMonth()->format('Y-m');
                app(\App\Services\Billing\BillingLedger::class)->closeLabSubscription($scope[0], $scope[1], $period);
            })->name('nexvary:billing:subscription-lab')->hourly()->withoutOverlapping(20);
        }
        $schedule->command('nexvary:billing:alerts')->everyFiveMinutes()->withoutOverlapping(10);
        $schedule->command('nexvary:billing:release-expired-holds')->everyMinute()->withoutOverlapping(5);
        $schedule->command('nexvary:billing:monthly-drafts')->dailyAt('03:20')->withoutOverlapping(60);
        $schedule->command('nexvary:billing:refresh-outbound-limits')->everyMinute()->withoutOverlapping(3);
        $schedule->command('nexvary:sms:dispatch')->everyMinute()->withoutOverlapping(10);
        $schedule->command('nexvary:pbx:apply-recording-consent')->everyMinute()->withoutOverlapping(5);
        $schedule->command('nexvary:pbx:expire-voicemail')->hourly()->withoutOverlapping(60);
        $schedule->command('nexvary:pbx:dispatch-voicemail-email')->everyMinute()->withoutOverlapping(10);
        if (config('notify.enabled')) {
            $schedule->command('nexvary:notify:deliver')->everyMinute()->withoutOverlapping(10);
        }
        $schedule->command('nexvary:pbx:dispatch-fax')->everyMinute()->withoutOverlapping(10);
        $schedule->command('nexvary:pbx:dispatch-fax-email')->everyMinute()->withoutOverlapping(10);
    })
    ->withMiddleware(function (Middleware $middleware) {
        // Only phone preview uses this middleware. Include early refusals in its request trace.
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \App\Http\Middleware\PhonePreviewDiagnostics::class,
        );
        $middleware->encryptCookies(except: ['__Host-nexvary-rtc']);
        $middleware->trimStrings(except: ['*.password', '*.password_confirmation', 'sip_password', 'smtp_password', 'current_password']);
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->validateCsrfTokens(except: ['webhooks/freeswitch/cdr', 'webhooks/freeswitch/outbound-admission', 'webhooks/freeswitch/recording-reservation', 'webhooks/telnyx']);

        $middleware->alias([
            'installed'     => EnsureInstalled::class,
            'nexvary.admin' => EnsureAdmin::class,
            'mobile.token'  => \App\Http\Middleware\EnsureMobileToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['sip_password', 'smtp_password', 'code', 'pin']);
        $exceptions->renderable(function (\Illuminate\Validation\ValidationException $e, $request) {
            if ($request->routeIs('email.*') && !$request->expectsJson()) {
                $e->redirectTo(route('email'));
            }
        });
        $exceptions->renderable(function (\Illuminate\Auth\AuthenticationException $e, $request) {
            if ($request->expectsJson() || $request->header('X-Inertia')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });
    })
    ->create();
