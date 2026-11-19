<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The password every factory user has, hashed once to keep tests fast.
     */
    protected static ?string $passwordHash = null;

    /**
     * Define the model's default state: a confirmed phone account whose
     * password is "password1".
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phone' => '9647'.fake()->unique()->numerify('#########'),
            'username' => fake()->unique()->regexify('[a-z]{10}'),
            'password' => static::$passwordHash ??= Hash::make('password1'),
            'phone_verified_at' => now(),
        ];
    }

    /**
     * Indicate that the account uses an email instead of a phone.
     */
    public function withEmail(?string $email = null): static
    {
        return $this->state(fn (array $attributes) => [
            'phone' => null,
            'phone_verified_at' => null,
            'email' => $email ?? fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
        ]);
    }

    /**
     * Indicate that the account has not confirmed its address yet.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone_verified_at' => null,
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the account comes from before passwords.
     */
    public function withoutPassword(): static
    {
        return $this->state(fn (array $attributes) => [
            'password' => null,
        ]);
    }

    /**
     * Indicate that the account is an admin.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_admin' => true,
        ]);
    }

    /**
     * Indicate that the user has not chosen a username yet.
     */
    public function withoutUsername(): static
    {
        return $this->state(fn (array $attributes) => [
            'username' => null,
        ]);
    }
}
