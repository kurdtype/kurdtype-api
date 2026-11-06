<?php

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
