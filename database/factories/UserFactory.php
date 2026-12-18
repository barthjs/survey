<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    private static ?string $password = null;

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
            'password' => self::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_active' => true,
            'is_admin' => false,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_enabled_at' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): self
    {
        return $this->state(['email_verified_at' => null]);
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }

    public function admin(): self
    {
        return $this->state(['is_admin' => true]);
    }

    /**
     * Indicate that the user has set up two factor authentication.
     */
    public function withTwoFactor(): self
    {
        return $this->state([
            'two_factor_secret' => Str::random(10),
            'two_factor_recovery_codes' => [
                Str::random(10),
                Str::random(10),
            ],
            'two_factor_enabled_at' => now(),
        ]);
    }
}
