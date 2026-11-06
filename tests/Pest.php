<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(LazilyRefreshDatabase::class)->in('Feature');

/**
 * Type a text across the whole test with an uneven, human rhythm.
 *
 * @return list<array{k: string, t: int}>
 */
function humanKeystrokes(string $text, int $durationSeconds = 15): array
{
    $keys = mb_str_split($text);
    $averageGap = $durationSeconds * 990 / count($keys);
    $rhythm = [0.7, 1.3, 0.9, 1.1];
    $time = 0.0;
    $keystrokes = [];

    foreach ($keys as $index => $key) {
        $time += $averageGap * $rhythm[$index % count($rhythm)];
        $keystrokes[] = ['k' => $key, 't' => (int) $time];
    }

    return $keystrokes;
}

/**
 * Type a text with the same gap between every pair of keys, like a script.
 *
 * @return list<array{k: string, t: int}>
 */
function robotKeystrokes(string $text, int $gapMilliseconds = 100): array
{
    return array_map(
        fn (string $key, int $index): array => ['k' => $key, 't' => ($index + 1) * $gapMilliseconds],
        mb_str_split($text),
        array_keys(mb_str_split($text)),
    );
}
