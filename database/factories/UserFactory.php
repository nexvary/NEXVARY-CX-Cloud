<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name'              => fake()->name(),
            'email'             => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password'          => Hash::make('password'),
            'remember_token'    => Str::random(10),
            'locale'            => 'en',
            'timezone'          => 'UTC',
            'mfa_enabled'       => false,
            'active'            => true,
        ];
    }

    public function withAuthenticator(): static
    {
        return $this->state(fn () => [
            'mfa_enabled' => true,
            'mfa_secret' => Crypt::encryptString((new Google2FA())->generateSecretKey()),
        ]);
    }
}
