<?php

use App\Models\Test;
use App\Models\User;
use App\Services\LeaderboardService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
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

/**
 * Take a whole test through the API. Each word is 4 letters and a space, so 10
 * words in 15 seconds is 40 WPM.
 */
function takeTest(User $user, int $wordCount = 10, string $startedAt = '2026-11-05 12:00:00', int $duration = 15): TestResponse
{
    Carbon::setTestNow($startedAt);
    $test = Test::factory()->for($user)->create(['duration_s' => $duration, 'words' => array_fill(0, $wordCount + 1, 'کتێب')]);
    Carbon::setTestNow(Carbon::parse($startedAt)->addSeconds($duration));
    Sanctum::actingAs($user);

    return test()->postJson("/api/v1/tests/{$test->id}/finish", [
        'keystrokes' => humanKeystrokes(str_repeat('کتێب ', $wordCount), $duration),
    ]);
}

/**
 * Put a user on the boards with a completed test, without going through the API.
 */
function rankUser(User $user, float $wpm, int $duration = 15, string $finishedAt = '2026-11-05 12:00:00'): Test
{
    $test = Test::factory()->for($user)->completed($wpm)->create(['duration_s' => $duration, 'finished_at' => $finishedAt]);
    app(LeaderboardService::class)->record($test);

    return $test;
}

/**
 * Each user's WPM on a board, best first, read back from the packed scores.
 *
 * @return array<int, float>
 */
function boardWpms(string $key): array
{
    $leaderboard = app(LeaderboardService::class);

    return array_map(fn (string|float $score): float => $leaderboard->wpmFromScore((float) $score), Redis::zrevrange($key, 0, -1, true));
}

/**
 * One user's WPM on a board, or null when they are not on it.
 */
function boardWpm(string $key, int $userId): ?float
{
    return boardWpms($key)[$userId] ?? null;
}

/**
 * Answer Turnstile checks without calling Cloudflare. A token "fail" is
 * refused, like a bot's would be; any other token passes.
 */
function fakeTurnstile(): void
{
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => fn (HttpRequest $request) => Http::response(
            $request['response'] === 'fail'
                ? ['success' => false, 'error-codes' => ['invalid-input-response']]
                : ['success' => true],
        ),
    ]);
}
