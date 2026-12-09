<?php

use App\Http\Middleware\RequireLocalPbx;
use App\Http\Middleware\RequireGatewayManagement;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as HttpRoute;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('registers V1 PBX actions behind the authenticated administrator and their scoped switch gates', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (HttpRoute $route) => str_starts_with($route->getName() ?? '', 'pbx.'));

    expect($routes->count())->toBeGreaterThan(80);
    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();
        $name = $route->getName();
        $this->assertContains('auth', $middleware, $name);
        $this->assertContains('nexvary.admin', $middleware, $name);
        $usesManagedAdapter = \Illuminate\Support\Str::startsWith($name, ['pbx.trunks.', 'pbx.dids.', 'pbx.inbound_routes.']);
        $gate = ($usesManagedAdapter || str_starts_with($name, 'pbx.outbound_routes.')) ? RequireGatewayManagement::class : RequireLocalPbx::class;
        $this->assertContains($gate, $middleware, $name);
        if (str_starts_with($name, 'pbx.outbound_routes.')) {
            $this->assertContains(\App\Http\Middleware\RequireOutboundManagement::class, $middleware, $name);
        }
        if ($route->getActionName() !== 'Closure') {
            $this->assertTrue(method_exists($route->getControllerClass(), $route->getActionMethod()), $name);
        }
    }
});

it('rejects ordinary Android tokens at every scoped management route before an operation can run', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $token = $admin->createToken('v1-test-phone', ['mobile'])->plainTextToken;
    $this->withoutMiddleware(ThrottleRequests::class);
    $publicMobile = [
        'mobile.status', 'mobile.alerts', 'mobile.extensions', 'mobile.calls.active', 'mobile.calls',
        'mobile.sms', 'mobile.sms.messages', 'mobile.contacts.index', 'mobile.contacts.create',
        'mobile.contacts.show', 'mobile.contacts.update', 'mobile.pair.exchange',
    ];
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (HttpRoute $route) =>
        str_starts_with($route->getName() ?? '', 'mobile.') && !in_array($route->getName(), $publicMobile, true));

    expect($routes->count())->toBeGreaterThan(45);
    foreach ($routes as $route) {
        $name = $route->getName();
        $middleware = $route->gatherMiddleware();
        $this->assertContains('auth:sanctum', $middleware, $name);
        $this->assertContains('mobile.token:mobile', $middleware, $name);
        $this->assertNotEmpty(array_filter($middleware,
            fn ($guard) => str_starts_with($guard, 'mobile.token:mobile.') && $guard !== 'mobile.token:mobile.pair'), $name);
        $params = [];
        foreach ($route->parameterNames() as $parameter) {
            $params[$parameter] = in_array($parameter, ['tokenId', 'version'], true)
                ? '1' : '00000000-0000-4000-8000-000000000001';
        }
        $response = $this->withToken($token)->json($route->methods()[0], route($name, $params));
        $this->assertContains($response->status(), [403, 404], $name);
        auth()->forgetGuards();
    }
});
