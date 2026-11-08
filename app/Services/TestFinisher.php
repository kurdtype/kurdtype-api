<?php

namespace App\Services;

use App\Enums\TestStatus;
use App\Exceptions\TestAlreadyFinished;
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
     * The leaderboard is updated only after the commit, so a rolled-back finish
     * cannot reach Redis. The result is safe by then, so a Redis failure is
     * reported and leaves the rank empty, and leaderboard:rebuild can repair it.
     *
     * @param  list<array{k: string, t: int}>  $keystrokes
     *
     * @throws TestAlreadyFinished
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
                throw new TestAlreadyFinished;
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
        }

        return $finishedTest;
    }
}
