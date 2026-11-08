<?php

namespace Database\Seeders;

use App\Models\Word;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Makes the words table match database/data/words_ckb.txt.
 *
 * The file is the source of truth, so words removed from it leave the table
 * and running this again is always safe. Finished tests keep their own copy of
 * their words, so they are not affected. A line's position in the file becomes
 * its frequency_rank: keep the most common words at the top.
 */
class WordSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $words = $this->readWords();

        if ($words->isEmpty()) {
            throw new RuntimeException('words_ckb.txt has no words in it.');
        }

        DB::transaction(function () use ($words): void {
            Word::query()->delete();

            $words
                ->map(fn (string $word, int $index): array => [
                    'word' => $word,
                    'length' => mb_strlen($word),
                    'frequency_rank' => $index + 1,
                ])
                ->chunk(500)
                ->each(fn (Collection $rows) => Word::query()->insert($rows->all()));
        });
    }

    /**
     * Read the unique words from the file, in file order.
     *
     * Editors can leave a byte order mark on the first line and Windows line
     * endings on all of them. A space inside a line is a mistake: the test
     * joins words with spaces, so that line would be two words on screen.
     *
     * @return Collection<int, string>
     */
    private function readWords(): Collection
    {
        return File::lines(database_path('data/words_ckb.txt'))
            ->map(fn (string $line): string => Str::trim(Str::replaceStart("\u{FEFF}", '', $line)))
            ->filter()
            ->each(function (string $word): void {
                if (preg_match('/\s/u', $word) === 1) {
                    throw new RuntimeException("words_ckb.txt has a line with a space in it: {$word}");
                }
            })
            ->unique()
            ->values()
            ->collect();
    }
}
