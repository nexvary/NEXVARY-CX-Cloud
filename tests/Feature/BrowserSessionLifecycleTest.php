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
