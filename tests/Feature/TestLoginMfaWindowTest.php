<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\TestLoginMfa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class TestLoginMfaWindowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['nexvary.installed' => true, 'app.url' => 'http://localhost']);
        $this->travelTo(Carbon::parse('2027-01-31 12:00:00 UTC'));
    }

    private function action(string $action, int $exit = 0): void
    {
        $this->artisan('nexvary:test-login-mfa', ['action' => $action])->assertExitCode($exit);
    }

    public function test_tenant_password_required_and_existing_session_rechallenged_after_calendar_month(): void
    {
        $user = User::factory()->withAuthenticator()->create(['tenant_id' => Tenant::factory()->create()->id]);
        $this->action('start');
        $this->post('http://localhost/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('http://localhost/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'))->assertSessionHas(TestLoginMfa::SESSION)
            ->assertSessionMissing('mfa_verified_generation');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'mfa.test_login_paused']);
        $this->action('finish');
        $this->travelTo(Carbon::parse('2027-02-28 11:59:59 UTC'));
        $this->action('finish', 1);
        $this->action('start', 1);
        $this->get('http://localhost/profile')->assertOk();
        $this->travel(1)->second();
        $this->get('http://localhost/profile')->assertRedirect(route('mfa'))->assertSessionHas('mfa_pending', true);
        $this->assertSame($user->mfa_secret, $user->fresh()->mfa_secret);
        $this->assertTrue($user->fresh()->mfa_enabled);
    }

    public function test_native_owner_without_authenticator_recovers_required_enrollment_on_restore(): void
    {
        $owner = User::factory()->create([
            'uses_native_owner_login' => true, 'system_owner' => 1, 'tenant_id' => null, 'email' => null,
        ]);
        $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
        $this->action('start');
        $this->travel(45)->days();
        $this->post('http://localhost/login', ['email' => 'nexvary.com', 'password' => 'password'])
            ->assertRedirect(route('dashboard'))->assertSessionHas(TestLoginMfa::SESSION);
        $this->get('http://localhost/profile')->assertOk();
        $this->action('restore');
        $this->get('http://localhost/profile')->assertRedirect(route('settings.mfa.enroll'));
        $this->assertFalse($owner->fresh()->mfa_enabled);
    }

    public function test_production_and_unrelated_hosts_never_honor_test_state(): void
    {
        $user = User::factory()->withAuthenticator()->create();
        $this->action('start');
        $this->assertNull(TestLoginMfa::current(\Illuminate\Http\Request::create('https://unrelated.test')));
        config(['app.url' => 'https://cx.erthi.org']);
        $this->action('finish', 1);
        $this->assertNull(TestLoginMfa::current(\Illuminate\Http\Request::create('https://cx.erthi.org')));
        config(['app.url' => 'http://localhost', 'app.env' => 'production']);
        $this->app->instance('env', 'production');
        $this->action('start', 1);
        $this->assertNull(TestLoginMfa::current(\Illuminate\Http\Request::create('http://localhost')));
        $this->app->instance('env', 'testing');
        config(['app.env' => 'testing']);
        $this->action('restore');
        $this->post('http://localhost/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mfa'));
    }
}
