<?php

namespace App\Services;

use App\Enums\LeaderboardPeriod;
use App\Events\LeaderboardUpdated;
use App\Models\Test;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redis;

/**
 * Keeps the leaderboards in Redis sorted sets, one for all time and one for
 * each day per test length. The member is the user id and the score is their
 * best WPM with the time they first reached it, packed by scoreFor(). Everything
 * else on a row comes from the tests table.
 *
 * People without a username stay off the boards, because a row must show a
 * name. Choosing a name adds the scores they already earned.
 */
class LeaderboardService
{
    /**
     * How many people a board shows.
     */
    public const int TOP_SIZE = 50;

    /**
     * Where a day starts and ends. The audience is in Kurdistan, so a daily
     * board must turn over at their midnight rather than at UTC's.
     */
    public const string DAY_TIMEZONE = 'Asia/Baghdad';

    /**
     * How long a daily board stays in Redis after its last score.
     */
    public const int DAILY_TTL_SECONDS = 2 * 24 * 60 * 60;

    /**
     * How many days back a rebuild refills: a board older than this has expired.
     */
    private const int REBUILT_PAST_DAYS = 2;

    /**
     * How far a score shifts WPM, in hundredths, to make room for the time.
     * Unix seconds fit below it until the year 2286, and 300 WPM shifted by it
     * stays a whole number that a double holds exactly.
     */
    private const int TIME_SLOTS = 10_000_000_000;

    /**
     * Put a completed test on its boards.
     *
     * @return int|null The user's all-time rank for this test length, or null outside the top 50.
     */
    public function record(Test $test): ?int
    {
        if ($test->user->username === null) {
            return null;
        }

        $score = $this->scoreFor($test->wpm, $test->finished_at);

        $this->store($test->duration_s, LeaderboardPeriod::Daily, $this->dayOf($test->finished_at), $test->user_id, $score);
        $rank = $this->store($test->duration_s, LeaderboardPeriod::All, null, $test->user_id, $score);

        return $rank <= self::TOP_SIZE ? $rank : null;
    }

    /**
     * Add the scores someone earned before they chose a username.
     */
    public function addExistingScores(User $user): void
    {
        foreach ($this->bestTestsPerBoard(userId: $user->id) as $best) {
            $this->store($best->duration_s, LeaderboardPeriod::All, null, $user->id, $this->scoreFor($best->wpm, $best->finished_at));
        }

        [$startOfToday, $startOfTomorrow] = $this->dayBounds($this->today());

        foreach ($this->bestTestsPerBoard($startOfToday, $startOfTomorrow, $user->id) as $best) {
            $this->store($best->duration_s, LeaderboardPeriod::Daily, $this->today(), $user->id, $this->scoreFor($best->wpm, $best->finished_at));
        }
    }

    /**
     * Take someone off every board, for example when an admin deletes them.
     * Boards they were showing on are broadcast again without them.
     */
    public function forget(int $userId): void
    {
        foreach (Test::DURATIONS as $duration) {
            $this->removeFromBoards($userId, $duration);
        }
    }

    /**
     * Put someone's boards for one test length back in line with their
     * remaining tests, after one of their results was deleted. They drop to
     * their next best, or off the board if nothing is left.
     */
    public function refresh(User $user, int $duration): void
    {
        $this->removeFromBoards($user->id, $duration);

        if ($user->username === null) {
            return;
        }

        foreach ($this->bestTestsPerBoard(userId: $user->id) as $best) {
            if ((int) $best->duration_s === $duration) {
                $this->store($duration, LeaderboardPeriod::All, null, $user->id, $this->scoreFor($best->wpm, $best->finished_at));
            }
        }

        foreach ($this->recentDates() as $date) {
            [$startOfDay, $startOfNextDay] = $this->dayBounds($date);

            foreach ($this->bestTestsPerBoard($startOfDay, $startOfNextDay, $user->id) as $best) {
                if ((int) $best->duration_s === $duration) {
                    $this->store($duration, LeaderboardPeriod::Daily, $date, $user->id, $this->scoreFor($best->wpm, $best->finished_at));
                }
            }
        }
    }

    /**
     * The top of a board, best first.
     *
     * @return list<LeaderboardEntry>
     */
    public function top(int $duration, LeaderboardPeriod $period): array
    {
        $date = $period === LeaderboardPeriod::Daily ? $this->today() : null;
        $scores = Redis::zrevrange($this->key($duration, $date), 0, self::TOP_SIZE - 1, true);
        $ranks = array_flip(array_keys($scores));

        return $this->entries(
            array_map(fn (int $position): int => $position + 1, $ranks),
            $scores,
            $duration,
            $date,
        );
    }

    /**
     * One person's row on a board, wherever they rank, or null if they are not on it.
     */
    public function entryFor(User $user, int $duration, LeaderboardPeriod $period): ?LeaderboardEntry
    {
        $date = $period === LeaderboardPeriod::Daily ? $this->today() : null;
        $key = $this->key($duration, $date);
        $position = Redis::zrevrank($key, (string) $user->id);

        if (! is_int($position)) {
            return null;
        }

        return $this->entries([$user->id => $position + 1], [$user->id => Redis::zscore($key, (string) $user->id)], $duration, $date)[0] ?? null;
    }

    /**
     * Refill every board from the tests table, so that the database decides
     * who is on them. Each board swaps in one step, and readers never see one
     * half-filled.
     *
     * Daily boards are refilled for as long as one can still be alive. A test
     * finished while the rebuild was reading is added back at the end.
     *
     * @return int How many boards were written.
     */
    public function rebuild(): int
    {
        $startedAt = now();
        $boards = [];

        foreach (Test::DURATIONS as $duration) {
            $boards[$this->key($duration, null)] = [];
        }

        foreach ($this->bestTestsPerBoard() as $best) {
            $boards[$this->key($best->duration_s, null)][$best->user_id] = $this->scoreFor($best->wpm, $best->finished_at);
        }

        foreach ($this->recentDates() as $date) {
            [$startOfDay, $startOfNextDay] = $this->dayBounds($date);

            foreach (Test::DURATIONS as $duration) {
                $boards[$this->key($duration, $date)] = [];
            }

            foreach ($this->bestTestsPerBoard($startOfDay, $startOfNextDay) as $best) {
                $boards[$this->key($best->duration_s, $date)][$best->user_id] = $this->scoreFor($best->wpm, $best->finished_at);
            }
        }

        foreach ($boards as $key => $scores) {
            $this->replaceBoard($key, $scores);
        }

        Test::query()->completed()->where('finished_at', '>=', $startedAt)->with('user:id,username')
            ->get(['id', 'user_id', 'duration_s', 'wpm', 'finished_at'])
            ->each(fn (Test $test): ?int => $this->record($test));

        return count($boards);
    }

    /**
     * The Redis key of a board. Pass a date for a daily board.
     */
    public function key(int $duration, ?string $date): string
    {
        return $date === null ? "lb:{$duration}:all" : "lb:{$duration}:day:{$date}";
    }

    /**
     * The sorted-set score for a WPM reached at a moment. Higher WPM always
     * scores higher, and for the same WPM an earlier moment scores higher, so
     * whoever reached a speed first ranks first and ZADD GT keeps their time.
     */
    public function scoreFor(float $wpm, Carbon $achievedAt): float
    {
        return round($wpm * 100) * self::TIME_SLOTS + (self::TIME_SLOTS - 1 - $achievedAt->getTimestamp());
    }

    /**
     * The WPM a sorted-set score holds.
     */
    public function wpmFromScore(float $score): float
    {
        return intdiv((int) $score, self::TIME_SLOTS) / 100;
    }

    /**
     * The dates whose daily boards can still be in Redis, today first.
     *
     * @return list<string>
     */
    private function recentDates(): array
    {
        return array_map(
            fn (int $daysAgo): string => now(self::DAY_TIMEZONE)->subDays($daysAgo)->format('Y-m-d'),
            range(0, self::REBUILT_PAST_DAYS),
        );
    }

    /**
     * Remove someone from the all-time and recent daily boards of one test
     * length. A board where they were in the top is broadcast again, so open
     * pages stop showing them.
     */
    private function removeFromBoards(int $userId, int $duration): void
    {
        $boards = [[LeaderboardPeriod::All, null], ...array_map(fn (string $date): array => [LeaderboardPeriod::Daily, $date], $this->recentDates())];

        foreach ($boards as [$period, $date]) {
            $key = $this->key($duration, $date);
            $position = Redis::zrevrank($key, (string) $userId);

            if (! is_int($position)) {
                continue;
            }

            Redis::zrem($key, (string) $userId);

            if ($position < self::TOP_SIZE && ($period === LeaderboardPeriod::All || $date === $this->today())) {
                rescue(fn () => LeaderboardUpdated::dispatch($duration, $period));
            }
        }
    }

    /**
     * The date a moment falls on in the leaderboard's timezone.
     */
    private function dayOf(Carbon $moment): string
    {
        return $moment->copy()->setTimezone(self::DAY_TIMEZONE)->format('Y-m-d');
    }

    /**
     * Today's date in the leaderboard's timezone.
     */
    private function today(): string
    {
        return now(self::DAY_TIMEZONE)->format('Y-m-d');
    }

    /**
     * When a date starts and when the next one starts, in UTC as the database
     * stores them.
     *
     * @return array{Carbon, Carbon}
     */
    private function dayBounds(string $date): array
    {
        $startOfDay = Carbon::parse($date, self::DAY_TIMEZONE)->startOfDay();

        return [$startOfDay->copy()->utc(), $startOfDay->copy()->addDay()->utc()];
    }

    /**
     * Raise one score and report where it ranks. ZADD with GT never lowers a
     * score, so a worse test or a slow request cannot undo a better one.
     *
     * With CH it also says whether the score moved. Only a move inside the top
     * of the board changes what people see, so only that is broadcast, and a
     * failed broadcast must not cost the user their rank.
     *
     * @return int The rank on this board, counting from 1.
     */
    private function store(int $duration, LeaderboardPeriod $period, ?string $date, int $userId, float $score): int
    {
        $key = $this->key($duration, $date);

        [$changed, $position] = Redis::transaction(function ($redis) use ($key, $period, $userId, $score): void {
            $redis->zAdd($key, ['GT', 'CH'], $score, (string) $userId);
            $redis->zRevRank($key, (string) $userId);

            if ($period === LeaderboardPeriod::Daily) {
                $redis->expire($key, self::DAILY_TTL_SECONDS);
            }
        });

        if ($changed > 0 && $position < self::TOP_SIZE) {
            rescue(fn () => LeaderboardUpdated::dispatch($duration, $period));
        }

        return $position + 1;
    }

    /**
     * Swap a whole board for new scores in one step.
     *
     * @param  array<int, float>  $scores  Score by user id, from scoreFor().
     */
    private function replaceBoard(string $key, array $scores): void
    {
        Redis::transaction(function ($redis) use ($key, $scores): void {
            $redis->del($key);

            foreach (array_chunk($scores, 1000, true) as $chunk) {
                $redis->zAdd($key, ...collect($chunk)->flatMap(fn (float $score, int $userId): array => [$score, (string) $userId])->all());
            }

            if ($scores !== [] && str_contains($key, ':day:')) {
                $redis->expire($key, self::DAILY_TTL_SECONDS);
            }
        });
    }

    /**
     * Each named user's best test per test length, optionally within a period.
     * When two tests tie, the earlier one counts, as it does in bestTests().
     *
     * @return Collection<int, Test>
     */
    private function bestTestsPerBoard(?Carbon $from = null, ?Carbon $until = null, ?int $userId = null): Collection
    {
        $rankedTests = Test::query()
            ->completed()
            ->join('users', 'users.id', '=', 'tests.user_id')
            ->whereNotNull('users.username')
            ->when($from !== null, fn ($query) => $query->where('tests.finished_at', '>=', $from)->where('tests.finished_at', '<', $until))
            ->when($userId !== null, fn ($query) => $query->where('tests.user_id', $userId))
            ->select(['tests.duration_s', 'tests.user_id', 'tests.wpm', 'tests.finished_at'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY tests.duration_s, tests.user_id ORDER BY tests.wpm DESC, tests.finished_at ASC) AS position_for_user');

        return Test::query()
            ->fromSub($rankedTests, 'tests')
            ->where('position_for_user', 1)
            ->get(['duration_s', 'user_id', 'wpm', 'finished_at']);
    }

    /**
     * Fill in the rows for ranked users. Two queries, whatever the size of the
     * board. A user whose tests are gone is left out rather than shown half empty.
     *
     * @param  array<int, int>  $ranks  Rank by user id, best first.
     * @param  array<int, float|string>  $scores  Sorted-set score by user id.
     * @return list<LeaderboardEntry>
     */
    private function entries(array $ranks, array $scores, int $duration, ?string $date): array
    {
        $bestTests = $this->bestTests(array_keys($ranks), $duration, $date)->keyBy('user_id');
        $entries = [];

        foreach ($ranks as $userId => $rank) {
            $bestTest = $bestTests->get($userId);

            if ($bestTest !== null) {
                $entries[] = new LeaderboardEntry(
                    rank: $rank,
                    username: $bestTest->user->username,
                    avatarUrl: $bestTest->user->avatarUrl(),
                    wpm: $this->wpmFromScore((float) $scores[$userId]),
                    accuracy: $bestTest->accuracy,
                    achievedAt: $bestTest->finished_at,
                );
            }
        }

        return $entries;
    }

    /**
     * The test behind each user's score on a board. When two tests tie, the
     * earlier one counts, because a later test has to beat a best.
     *
     * @param  list<int>  $userIds
     * @return Collection<int, Test>
     */
    private function bestTests(array $userIds, int $duration, ?string $date): Collection
    {
        [$from, $until] = $date === null ? [null, null] : $this->dayBounds($date);

        $rankedTests = Test::query()
            ->completed()
            ->where('duration_s', $duration)
            ->whereIn('user_id', $userIds)
            ->when($from !== null, fn ($query) => $query->where('finished_at', '>=', $from)->where('finished_at', '<', $until))
            ->select(['user_id', 'accuracy', 'finished_at'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY wpm DESC, finished_at ASC) AS position_for_user');

        return Test::query()
            ->fromSub($rankedTests, 'tests')
            ->where('position_for_user', 1)
            ->with('user:id,username,avatar_path')
            ->get();
    }
}
