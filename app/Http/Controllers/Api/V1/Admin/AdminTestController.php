<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\TestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListSuspiciousTestsRequest;
use App\Http\Resources\AdminTestCollection;
use App\Models\Test;
use App\Services\LeaderboardService;
use Illuminate\Http\Response;

class AdminTestController extends Controller
{
    /**
     * How many results one page holds.
     */
    private const int PER_PAGE = 25;

    /**
     * A WPM that few real people reach, so a result this fast is worth a look.
     */
    private const int SUSPICIOUS_WPM = 150;

    /**
     * A result that reached this all-time rank or better when it finished is
     * worth a look too.
     */
    private const int SUSPICIOUS_RANK = 10;

    /**
     * How far back the list goes.
     */
    private const int SUSPICIOUS_DAYS = 30;

    /**
     * List recent results that are very fast or jumped into the top of a
     * board, newest first.
     */
    public function suspicious(ListSuspiciousTestsRequest $request): AdminTestCollection
    {
        $tests = Test::query()
            ->completed()
            ->where('finished_at', '>=', now()->subDays(self::SUSPICIOUS_DAYS))
            ->where(fn ($query) => $query
                ->where('wpm', '>=', self::SUSPICIOUS_WPM)
                ->orWhere('rank_at_finish', '<=', self::SUSPICIOUS_RANK))
            ->with('user:id,username')
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['id', 'user_id', 'duration_s', 'wpm', 'raw_wpm', 'accuracy', 'finished_at']);

        return AdminTestCollection::make($tests);
    }

    /**
     * Delete one result, and drop its owner to their next best on its boards.
     */
    public function destroy(Test $test, LeaderboardService $leaderboard): Response
    {
        $user = $test->user;
        $wasOnBoards = $test->status === TestStatus::Completed;

        $test->delete();

        if ($wasOnBoards) {
            $leaderboard->refresh($user, $test->duration_s);
        }

        return response()->noContent();
    }
}
