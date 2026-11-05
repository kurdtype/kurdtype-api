<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phone' => '9647'.fake()->unique()->numerify('#########'),
            'username' => fake()->unique()->regexify('[a-z]{10}'),
            'phone_verified_at' => now(),
        ];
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
