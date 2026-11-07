<?php

use App\Enums\RejectReason;
use App\Services\TestScorer;

/**
 * A person typing, as far as the server can see it.
 *
 * Gaps are log-normal, which is how measured inter-key times fall, with a fixed
 * speed for each pair of letters, a slower key at the start of a word, and the
 * short gaps of rolling over the keys. Mistakes are fixed with Backspace or
 * Ctrl+Backspace, or left in. Some words have a pause or a held key. `twoLetter`
 * is the share of letters typed on a key that sends two letters at one time.
 *
 * `clock` is the step of the times that reach the server: 1ms is a plain
 * browser, 8ms a 125Hz USB keyboard, 16ms a browser or system that rounds time
 * to a screen frame, and 33ms a coarser one still.
 *
 * @param  list<string>  $words
 * @param  array{wpm: int, spread: float, typos: float, pauses: float, held: float, twoLetter: float, clock: float}  $typist
 * @return list<array{k: string, t: int}>
 */
function honestTypingLog(array $words, int $durationSeconds, array $typist): array
{
    $random = fn (): float => mt_rand(1, mt_getrandmax() - 1) / mt_getrandmax();
    $between = fn (float $low, float $high): float => $low + $random() * ($high - $low);
    $wrongLetters = ['ک', 'ب', 'ن', 'ر', 'ا'];

    $meanGap = 12000 / $typist['wpm'] / 1.08;
    $pairSpeeds = [];
    $keystrokes = [];
    $now = 0.0;
    $previous = ' ';

    $press = function (string $key) use (&$keystrokes, &$now, $typist): void {
        $keystrokes[] = ['k' => $key, 't' => (int) round(ceil($now / $typist['clock']) * $typist['clock'])];
    };

    $wait = function (string $from, string $to) use (&$now, &$pairSpeeds, $random, $between, $meanGap, $typist): void {
        $pairSpeeds[$from.$to] ??= $between(0.75, 1.3);
        $normal = sqrt(-2 * log($random())) * cos(2 * M_PI * $random());
        $gap = $meanGap * $pairSpeeds[$from.$to] * exp($typist['spread'] * $normal - $typist['spread'] ** 2 / 2);
        $now += ($random() < 0.05 ? $gap * 0.3 : $gap) * ($from === ' ' ? 1.25 : 1);
    };

    foreach ($words as $word) {
        $letters = mb_str_split($word);
        $sharedKeyIndex = null;

        foreach ($letters as $index => $letter) {
            if ($index === $sharedKeyIndex) {
                continue;
            }

            if ($random() < $typist['typos']) {
                $wrong = $wrongLetters[mt_rand(0, 4)];
                $wait($previous, $wrong);
                $press($wrong);
                $outcome = $random();

                if ($outcome < 0.6) {
                    $now += $between(150, 400);
                    $press('Backspace');
                } elseif ($outcome < 0.8) {
                    $now += $between(150, 400);
                    array_map($press, array_fill(0, $index + 1, 'Backspace'));

                    foreach (array_slice($letters, 0, $index) as $retyped) {
                        $wait($previous, $retyped);
                        $press($retyped);
                        $previous = $retyped;
                    }
                }
            }

            $wait($previous, $letter);
            $press($letter);
            $previous = $letter;

            if (isset($letters[$index + 1]) && $random() < $typist['twoLetter']) {
                $sharedKeyIndex = $index + 1;
                $press($letters[$sharedKeyIndex]);
                $previous = $letters[$sharedKeyIndex];
            }
        }

        if ($random() < $typist['held']) {
            $held = mt_rand(5, 18);
            $now += 500;

            for ($repeat = 0; $repeat < $held; $repeat++) {
                $now += 33.3;
                $press($previous);
            }

            $now += 300;

            for ($repeat = 0; $repeat < $held; $repeat++) {
                $now += 33.3;
                $press('Backspace');
            }
        }

        if ($random() < $typist['pauses']) {
            $now += $between(400, 3000);
        }

        $wait($previous, ' ');
        $press(' ');
        $previous = ' ';

        if ($now >= $durationSeconds * 1000) {
            break;
        }
    }

    return array_values(array_filter($keystrokes, fn (array $keystroke): bool => $keystroke['t'] <= $durationSeconds * 1000));
}

/**
 * Every kind of typist at one level of care. Variation shrinks as speed rises:
 * nobody averages 280 WPM with gaps as uneven as someone at 60.
 *
 * @param  list<float>  $clocks
 * @return list<array{duration: int, typist: array{wpm: int, spread: float, typos: float, pauses: float, held: float, twoLetter: float, clock: float}}>
 */
function honestTypists(float $typos, array $clocks = [1, 8, 16]): array
{
    $typists = [];

    foreach ([20, 40, 60, 80, 100, 130, 160, 200, 240, 280] as $wpm) {
        foreach ([15, 30, 60, 120] as $duration) {
            foreach ($clocks as $clock) {
                foreach ($wpm >= 200 ? [0.2, 0.3] : [0.25, 0.35, 0.5] as $spread) {
                    $typists[] = ['duration' => $duration, 'typist' => [
                        'wpm' => $wpm, 'spread' => $spread, 'typos' => $typos, 'pauses' => 0.02, 'held' => 0.01, 'twoLetter' => 0.02, 'clock' => $clock,
                    ]];
                }
            }
        }
    }

    return $typists;
}

/**
 * Enough served words for a test, drawn from words like the real list.
 *
 * @return list<string>
 */
function honestTestWords(int $count): array
{
    $words = ['کتێب', 'ئاو', 'جوان', 'باران', 'هاوڕێ', 'ڕۆژ', 'ماڵ', 'کوردستان', 'نان', 'شار', 'پیاو', 'گوڵ', 'برا', 'ژن', 'منداڵ', 'بچووک', 'قوتابخانە', 'مامۆستا', 'خۆشەویستی', 'زەوی'];

    return array_map(fn (): string => $words[mt_rand(0, count($words) - 1)], range(1, $count));
}

/**
 * Run a set of typists and list every rejection.
 *
 * @param  list<array{duration: int, typist: array<string, int|float>}>  $typists
 * @return list<array{0: string, 1: int, 2: array<string, int|float>}>
 */
function honestRejections(array $typists, int $seed): array
{
    $scorer = new TestScorer;
    $rejected = [];

    foreach ($typists as $index => ['duration' => $duration, 'typist' => $typist]) {
        mt_srand($seed * 1000 + $index);
        $words = honestTestWords($duration * 5);

        $score = $scorer->score($words, honestTypingLog($words, $duration, $typist), $duration, $duration * 1000 + 500);

        if ($score->rejectReason !== null) {
            $rejected[] = [$score->rejectReason->value, $duration, $typist];
        }
    }

    return $rejected;
}

it('never rejects a careful person on a fine clock, whatever their speed', function (int $seed, float $typos) {
    expect(honestRejections(honestTypists($typos, [1, 8]), $seed))->toBe([]);
})->with([
    'almost no mistakes' => [1, 0.005],
    'a mistake in fifty keys' => [2, 0.02],
    'a mistake in twenty keys' => [3, 0.05],
]);

it('rejects very few careful people on a coarse clock, even with two-letter keys', function (int $clock, float $worstShare) {
    $typists = honestTypists(0.02, [$clock]);

    $rejections = [...honestRejections($typists, 1), ...honestRejections($typists, 2)];

    expect(count($rejections) / (2 * count($typists)))->toBeLessThanOrEqual($worstShare)
        ->and(array_filter($rejections, fn (array $rejection): bool => $rejection[0] === RejectReason::RoboticTiming->value))->toBe([]);
})->with([
    'a 16ms clock' => [16, 0.01],
    'a 33ms clock' => [33, 0.05],
]);

it('at worst calls a very sloppy person a mismatch', function (int $seed) {
    $scorer = new TestScorer;
    $reasons = [];

    foreach (honestTypists(0.3, [1, 8]) as $index => ['duration' => $duration, 'typist' => $typist]) {
        mt_srand($seed * 1000 + $index);
        $words = honestTestWords($duration * 5);

        $reasons[] = $scorer->score($words, honestTypingLog($words, $duration, $typist), $duration, $duration * 1000)->rejectReason;
    }

    expect(array_filter($reasons, fn (?RejectReason $reason): bool => ! in_array($reason, [null, RejectReason::WordsMismatch], true)))->toBe([]);
})->with([1]);

it('does not let a held key or Ctrl+Backspace make the rhythm look robotic', function () {
    $typist = ['wpm' => 20, 'spread' => 0.35, 'typos' => 0.2, 'pauses' => 0, 'held' => 0.5, 'twoLetter' => 0, 'clock' => 1];
    mt_srand(7);
    $words = honestTestWords(75);

    $score = (new TestScorer)->score($words, honestTypingLog($words, 15, $typist), 15, 15000);

    expect($score->rejectReason)->not->toBe(RejectReason::RoboticTiming);
});
