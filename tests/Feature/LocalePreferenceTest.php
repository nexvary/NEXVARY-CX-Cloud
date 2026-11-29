<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('persists the signed-in account language and rejects unsupported languages', function () {
    config(['nexvary.installed' => true]);
    $user = User::factory()->create(['locale' => 'en']);
    $other = User::factory()->create(['locale' => 'en']);

    $this->patchJson(route('settings.locale'), ['locale' => 'ar'])->assertUnauthorized();
    $this->actingAs($user)->patchJson(route('settings.locale'), ['locale' => 'ar', 'user_id' => $other->id])
        ->assertOk()->assertExactJson(['locale' => 'ar']);
    $this->get('/info/about')->assertInertia(fn ($page) => $page->component('Info/About')->where('locale', 'ar'));
    $this->patchJson(route('settings.locale'), ['locale' => 'fr'])->assertUnprocessable()->assertJsonValidationErrors('locale');

    expect($user->fresh()->locale)->toBe('ar')->and($other->fresh()->locale)->toBe('en');
});
