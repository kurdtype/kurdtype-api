<?php

namespace App\Services;

use App\Exceptions\NoWordsAvailable;
use App\Models\Word;

/**
 * Picks random words for a typing test.
 */
class WordPicker
{
    /**
     * Pick exactly `$count` words.
     *
     * A 120 second test needs more words than a short list holds, so the whole
     * list is shuffled again each time it runs out. No word repeats until every
     * other word has been used.
     *
     * @return list<string>
     *
     * @throws NoWordsAvailable
     */
    public function pick(int $count): array
    {
        $words = Word::query()->pluck('word');

        if ($words->isEmpty()) {
            throw new NoWordsAvailable('The words table is empty. Run the WordSeeder.');
        }

        $pickedWords = [];

        while (count($pickedWords) < $count) {
            array_push($pickedWords, ...$words->shuffle()->all());
        }

        return array_slice($pickedWords, 0, $count);
    }
}
