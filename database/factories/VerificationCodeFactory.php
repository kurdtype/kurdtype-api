<?php

namespace Database\Factories;

use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use App\Models\VerificationCode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<VerificationCode>
 */
class VerificationCodeFactory extends Factory
{
    /**
     * Define the model's default state: a WhatsApp code for confirming a new
     * account, whose code is 123456.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'destination' => '9647'.fake()->numerify('#########'),
            'channel' => CodeChannel::Whatsapp,
            'purpose' => CodePurpose::Verify,
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->addSeconds(VerificationCode::TTL_SECONDS),
            'consumed_at' => null,
            'ip' => fake()->ipv4(),
        ];
    }

    /**
     * Indicate that the code goes to an email address.
     */
    public function email(?string $email = null): static
    {
        return $this->state(fn (array $attributes) => [
            'destination' => $email ?? fake()->unique()->safeEmail(),
            'channel' => CodeChannel::Email,
        ]);
    }

    /**
     * Indicate that the code resets a password.
     */
    public function reset(): static
    {
        return $this->state(fn (array $attributes) => [
            'purpose' => CodePurpose::Reset,
        ]);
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
