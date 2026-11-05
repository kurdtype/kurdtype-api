<?php

namespace Database\Factories;

use App\Models\OtpCode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<OtpCode>
 */
class OtpCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'phone' => '9647'.fake()->numerify('#########'),
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->addSeconds(OtpCode::TTL_SECONDS),
            'consumed_at' => null,
            'ip' => fake()->ipv4(),
        ];
    }

    /**
     * Indicate that the code has passed its expiry time.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subSecond(),
        ]);
    }

    /**
     * Indicate that the code has already been used or retired.
     */
    public function consumed(): static
    {
        return $this->state(fn (array $attributes) => [
            'consumed_at' => now(),
        ]);
    }
}
