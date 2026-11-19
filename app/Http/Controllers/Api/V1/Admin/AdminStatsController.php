<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminStatsRequest;
use App\Models\Test;
use App\Models\User;
use App\Services\LeaderboardService;
use App\Services\VisitorCounter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AdminStatsController extends Controller
{
    /**
     * The site's numbers: totals, and one row per day for the last few days.
     *
     * Days run midnight to midnight in the leaderboard's timezone. A sign-up
     * counts on the day its address was confirmed.
     */
    public function __invoke(AdminStatsRequest $request, VisitorCounter $counter): JsonResponse
    {
        $dates = $counter->lastDates((int) ($request->validated('days') ?? 30));
        $since = Carbon::parse($dates[0], LeaderboardService::DAY_TIMEZONE)->startOfDay()->utc();
        $offset = now(LeaderboardService::DAY_TIMEZONE)->format('P');

        $confirmedAt = 'COALESCE(email_verified_at, phone_verified_at)';
        $signups = $this->countPerDay(
            User::query()->whereRaw("{$confirmedAt} >= ?", [$since]),
            $confirmedAt,
            $offset,
        );
        $testsCompleted = $this->countPerDay(
            Test::query()->completed()->where('finished_at', '>=', $since),
            'finished_at',
            $offset,
        );
        $visits = $counter->countsFor($dates);
        $today = $counter->today();

        return response()->json(['data' => [
            'totals' => [
                'users' => User::query()->count(),
                'verified_users' => User::query()->where(fn ($query) => $query->whereNotNull('email_verified_at')->orWhereNotNull('phone_verified_at'))->count(),
                'tests_completed' => Test::query()->completed()->count(),
                'visitors_today' => $counter->uniqueVisitors(1),
                'visitors_7_days' => $counter->uniqueVisitors(7),
                'visitors_30_days' => $counter->uniqueVisitors(30),
                'views_today' => $visits[$today]['views'] ?? $counter->countsFor([$today])[$today]['views'],
            ],
            'daily' => array_map(fn (string $date): array => [
                'date' => $date,
                'visitors' => $visits[$date]['visitors'],
                'views' => $visits[$date]['views'],
                'signups' => (int) ($signups[$date] ?? 0),
                'tests_completed' => (int) ($testsCompleted[$date] ?? 0),
            ], $dates),
        ]]);
    }

    /**
     * Count rows per local date of a UTC timestamp column.
     *
     * @param  Builder<Model>  $query
     * @return Collection<string, int>
     */
    private function countPerDay($query, string $column, string $offset): Collection
    {
        return $query
            ->toBase()
            ->selectRaw("DATE(CONVERT_TZ({$column}, '+00:00', ?)) AS day, COUNT(*) AS total", [$offset])
            ->groupBy('day')
            ->pluck('total', 'day');
    }
}
