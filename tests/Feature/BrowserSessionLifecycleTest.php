<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('invalidates a web login after the credential or account state changes', function (array $changes) {
    config(['nexvary.installed' => true]);
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();

    $user->update($changes);
    auth()->forgetGuards();
    $this->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest('web');
})->with([
    'password changed' => [['password' => 'New synthetic password']],
    'account suspended' => [['active' => false]],
]);

it('rejects a suspended tenant login and an old session after reactivation', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $credentials = ['email' => $user->email, 'password' => 'password'];

    $this->post('/login', $credentials)->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();
    // Reactivation must invalidate sessions even if they were idle throughout suspension.
    $tenant->update(['status' => 'suspended']);
    $tenant->increment('access_generation');
    $tenant->update(['status' => 'active']);
    auth()->forgetGuards();
    $this->get('/dashboard')->assertRedirect('/login');

    $tenant->update(['status' => 'suspended']);
    $this->post('/login', $credentials)->assertSessionHasErrors('email');
    $this->assertGuest('web');

    $tenant->update(['status' => 'active']);
    $this->post('/login', $credentials)->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();
});
