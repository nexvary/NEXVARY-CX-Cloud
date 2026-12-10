<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Install\Installation;
use App\Services\Install\NativeOwnerInstallation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class NativeOwnerInstallationTest extends TestCase
{
    use RefreshDatabase;

    private string $privateStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->privateStorage = sys_get_temp_dir().'/nexvary-owner-test-'.bin2hex(random_bytes(12));
        mkdir($this->privateStorage, 0700);
        $this->app->useStoragePath($this->privateStorage);
        config(['nexvary.native_owner_setup' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->privateStorage);
        parent::tearDown();
    }

    public function test_fresh_owner_uses_reserved_login_and_no_synthetic_mailbox(): void
    {
        $password = bin2hex(random_bytes(32));
        $setup = app(NativeOwnerInstallation::class);
        $this->assertTrue($setup->provision($password));
        $owner = User::query()->sole();
        $this->assertTrue($owner->isSystemOwner());
        $this->assertSame('nexvary.com', $owner->nativeOwnerLogin());
        $this->assertNull($owner->email);
        $this->assertNotSame($password, $owner->password);
        $this->assertTrue(Hash::check($password, $owner->password));
        $this->assertTrue(Installation::finished());

        $this->post(route('login.post'), ['email' => 'nexvary.com', 'password' => $password])
            ->assertRedirect(route('settings.mfa.enroll'));
        $this->assertAuthenticatedAs($owner);
        $this->withoutMiddleware()->actingAs($owner)->patch(route('profile.update'), [
            'name' => 'New display name', 'locale' => 'en', 'timezone' => 'UTC',
            'uses_native_owner_login' => false, 'username' => 'replacement',
        ])->assertRedirect(route('profile'));
        $this->patchJson(route('api.user'), ['username' => 'replacement'])->assertMethodNotAllowed();
        $this->assertSame('nexvary.com', $owner->fresh()->nativeOwnerLogin());

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.from.address' => 'notifications@example.test',
        ]);
        $this->post(route('email.test'), ['operation' => 'send', 'password' => $password])
            ->assertRedirect(route('email'))
            ->assertSessionHas('error', 'Sending a test message requires an email address on your account.');
    }

    public function test_retries_recover_the_same_owner_and_never_reset_password(): void
    {
        $setup = app(NativeOwnerInstallation::class);
        $password = bin2hex(random_bytes(32));
        $this->assertTrue($setup->provision($password));
        $before = User::query()->sole();

        // Recover a DB commit that was followed by an interrupted marker write.
        unlink(storage_path('installed'));
        $this->assertTrue($setup->provision($password));
        $this->assertFalse($setup->provision(bin2hex(random_bytes(32))));
        $this->assertSame($before->id, User::query()->sole()->id);
        $this->assertSame($before->password, User::query()->sole()->password);
        $this->assertSame(1, Tenant::count());
    }

    public function test_native_setup_refuses_existing_accounts_and_managed_mode(): void
    {
        $setup = app(NativeOwnerInstallation::class);
        config(['nexvary.freeswitch.fusionpbx' => true]);
        $this->assertFalse($setup->provision(bin2hex(random_bytes(32))));
        $this->assertDatabaseCount('users', 0);

        config(['nexvary.freeswitch.fusionpbx' => false]);
        $existing = User::factory()->create(['name' => 'nexvary.com']);
        $this->assertFalse($setup->provision(bin2hex(random_bytes(32))));
        $this->assertNull($existing->fresh()->nativeOwnerLogin());
        $this->assertFalse(Installation::finished());
    }
}
