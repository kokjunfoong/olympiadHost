<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role_id' => 4, // legacy default (Examiner); withoutRole() clears it
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /** No legacy role: the user has only the grants a test gives it. */
    public function withoutRole(): static
    {
        return $this->state(fn () => ['role_id' => null, 'team' => null]);
    }

    /** A read-only login: `view` on every delegation, nothing else. */
    public function readOnly(): static
    {
        return $this->withoutRole()->afterCreating(fn (\App\Models\User $u) => $u->grantRole('read-only'));
    }
}
