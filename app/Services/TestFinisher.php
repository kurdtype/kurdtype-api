<?php

namespace App\Services;

use App\Enums\TestStatus;
use App\Exceptions\TestNotStarted;
use App\Models\Test;
use Illuminate\Support\Facades\DB;

/**
 * Finishes a test: scores it, saves the result, spots a personal best and
 * updates the leaderboard.
 */
class TestFinisher
{
    public function __construct(private TestScorer $scorer, private LeaderboardService $leaderboard) {}

    /**
     * Finish a test exactly once.
     *
     * The row stays locked until the result is saved. Two requests sent at the
     * same moment would otherwise both see `started` and both be scored.
     *
     * Finishing it again returns the saved result unchanged, so a browser that
     * retries after a lost answer gets the result instead of an error. The
     * keystrokes of the repeat are ignored. Recording the same score again
     * changes no board and broadcasts nothing, but it gives the rank and puts
     * back a score that a Redis failure kept off the first time.
     *
     * The leaderboard is updated only after the commit, so a rolled-back finish
     * cannot reach Redis. The result is safe by then, so a Redis failure is
     * reported and leaves the rank empty, and leaderboard:rebuild can repair it.
     *
     * @param  list<array{k: string, t: int}>  $keystrokes
     *
     * @throws TestNotStarted
     */
    public function finish(Test $test, array $keystrokes): Test
    {
        $finishedTest = DB::transaction(function () use ($test, $keystrokes): Test {
            $lockedTest = Test::query()->lockForUpdate()->findOrFail($test->getKey());

            if ($lockedTest->status === TestStatus::Ready) {
                throw new TestNotStarted;
            }

            if ($lockedTest->status !== TestStatus::Started) {
                $lockedTest->isPersonalBest = $this->wasPersonalBest($lockedTest);

                return $lockedTest;
            }

            $finishedAt = now();
            $score = $this->scorer->score(
                $lockedTest->words,
                $keystrokes,
                $lockedTest->duration_s,
                (int) $lockedTest->started_at->diffInMilliseconds($finishedAt),
            );

            $bestWpmSoFar = $lockedTest->user->tests()
                ->completed()
                ->where('duration_s', $lockedTest->duration_s)
                ->max('wpm');

            $lockedTest->update([
                'status' => $score->rejectReason === null ? TestStatus::Completed : TestStatus::Rejected,
                'finished_at' => $finishedAt,
                'wpm' => $score->wpm,
                'raw_wpm' => $score->rawWpm,
                'accuracy' => $score->accuracy,
                'correct_chars' => $score->correctChars,
                'incorrect_chars' => $score->incorrectChars,
                'extra_chars' => $score->extraChars,
                'missed_chars' => $score->missedChars,
                'keystrokes' => $this->scorer->typingKeystrokes($keystrokes),
                'reject_reason' => $score->rejectReason,
            ]);

            $lockedTest->isPersonalBest = $score->rejectReason === null
                && ($bestWpmSoFar === null || $score->wpm > (float) $bestWpmSoFar);

            return $lockedTest;
        });

        if ($finishedTest->status === TestStatus::Completed) {
            $finishedTest->leaderboardRank = rescue(fn (): ?int => $this->leaderboard->record($finishedTest));

            if ($finishedTest->leaderboardRank !== null) {
                rescue(fn () => $finishedTest->update(['rank_at_finish' => $finishedTest->leaderboardRank]));
            }
        }

        return $finishedTest;
    }

    /**
     * Whether a saved result beat every completed test of its length before it.
     * Later tests are left out, so a repeat answers the same as the first time.
     */
    private function wasPersonalBest(Test $test): bool
    {
        return $test->status === TestStatus::Completed
            && ! $test->user->tests()
                ->completed()
                ->where('duration_s', $test->duration_s)
                ->where('finished_at', '<', $test->finished_at)
                ->where('wpm', '>=', $test->wpm)
                ->exists();
    }
}
