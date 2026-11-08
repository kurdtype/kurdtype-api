<?php

namespace Database\Factories;

use App\Enums\RejectReason;
use App\Enums\TestStatus;
use App\Models\Test;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Test>
 */
class TestFactory extends Factory
{
    /**
     * Define the model's default state: a 15 second test that has just started.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'duration_s' => 15,
            'words' => ['کتێب', 'ئاو', 'جوان'],
            'status' => TestStatus::Started,
            'started_at' => now(),
        ];
    }

    /**
     * Indicate that the words were served but nobody has typed yet.
     */
    public function ready(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TestStatus::Ready,
            'started_at' => null,
        ]);
    }

    /**
     * Indicate that the test passed every check at the given speed.
     */
    public function completed(float $wpm = 80.0): static
    {
        return $this->finished()->state(fn (array $attributes) => [
            'status' => TestStatus::Completed,
            'wpm' => $wpm,
            'raw_wpm' => $wpm,
        ]);
    }

    /**
     * Indicate that the test was refused at the given speed.
     */
    public function rejected(float $wpm = 400.0): static
    {
        return $this->finished()->state(fn (array $attributes) => [
            'status' => TestStatus::Rejected,
            'reject_reason' => RejectReason::WpmTooHigh,
            'wpm' => $wpm,
            'raw_wpm' => $wpm,
        ]);
    }

    /**
     * Fill in the columns every finished test has.
     */
    private function finished(): static
    {
        return $this->state(fn (array $attributes) => [
            'finished_at' => now(),
            'accuracy' => 96.5,
            'correct_chars' => 100,
            'incorrect_chars' => 4,
            'extra_chars' => 0,
            'missed_chars' => 0,
            'keystrokes' => [],
        ]);
    }
}
