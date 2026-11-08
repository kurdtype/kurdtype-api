<?php

namespace Database\Factories;

use App\Models\Word;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Word>
 */
class WordFactory extends Factory
{
    /**
     * Sorani letters, so factory words look like the real ones.
     *
     * @var list<string>
     */
    private const array LETTERS = ['ئ', 'ا', 'ب', 'پ', 'ت', 'ج', 'چ', 'د', 'ر', 'ڕ', 'ز', 'س', 'ش', 'ک', 'گ', 'ل', 'ڵ', 'م', 'ن', 'و', 'ۆ', 'ە', 'ی', 'ێ'];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $letters = fake()->unique()->randomElements(self::LETTERS, 6, true);

        return [
            'word' => implode('', $letters),
            'length' => count($letters),
            'frequency_rank' => fake()->numberBetween(1, 1000),
        ];
    }
}
