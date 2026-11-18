<?php

use App\Models\Test;
use App\Models\Word;
use Database\Seeders\WordSeeder;

it('fills the words table from the file, with the length in letters and the rank from the line', function () {
    $this->seed(WordSeeder::class);

    expect(Word::query()->count())->toBeGreaterThan(0);
    $firstWord = Word::query()->where('frequency_rank', 1)->sole();
    expect($firstWord->word)->toBe('ئاو')
        ->and($firstWord->length)->toBe(3);
});

it('replaces the old words each time it runs', function () {
    Word::factory()->create(['word' => 'کۆنەوشە']);

    $this->seed(WordSeeder::class);
    $countAfterFirstRun = Word::query()->count();
    $this->seed(WordSeeder::class);

    expect(Word::query()->where('word', 'کۆنەوشە')->exists())->toBeFalse()
        ->and(Word::query()->count())->toBe($countAfterFirstRun);
});

it('has enough different words that no test repeats one', function () {
    $this->seed(WordSeeder::class);

    expect(Word::query()->count())->toBeGreaterThanOrEqual(max(Test::DURATIONS) * Test::WORDS_PER_SECOND);
});

it('keeps every word in letters that a Sorani keyboard types', function () {
    $this->seed(WordSeeder::class);

    $untypeable = Word::query()->pluck('word')->reject(fn (string $word): bool => preg_match('/^[ئابپتجچحخدرڕزژسشعغفڤقکگلڵمنهەوۆیێ]+$/u', $word) === 1);

    expect($untypeable->all())->toBe([]);
});
