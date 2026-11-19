<?php

namespace App\Services;

use App\Models\DailyStat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redis;

/**
 * Counts visits and unique visitors per day, in the leaderboard's timezone.
 *
 * A visitor is the IP and browser together, mixed with the app's secret key.
 * Redis keeps only a HyperLogLog of those, which can count them but cannot
 * give any of them back, so no IP or visitor id is ever stored.
 */
class VisitorCounter
{
    /**
     * How long the Redis counts live: long enough to count unique visitors
     * over the last 30 days, and for the nightly copy to catch up.
     */
    private const int KEEP_SECONDS = 40 * 24 * 60 * 60;

    /**
     * Count one visit.
     */
    public function record(string $ip, string $userAgent): void
    {
        $date = $this->today();
        $visitor = hash_hmac('sha256', $ip.'|'.$userAgent, (string) config('app.key'));

        Redis::transaction(function ($redis) use ($date, $visitor): void {
            $redis->pfAdd($this->visitorsKey($date), [$visitor]);
            $redis->incr($this->viewsKey($date));
            $redis->expire($this->visitorsKey($date), self::KEEP_SECONDS);
            $redis->expire($this->viewsKey($date), self::KEEP_SECONDS);
        });
    }

    /**
     * Unique visitors over the last few days, today included. Someone who came
     * on several of those days counts once.
     */
    public function uniqueVisitors(int $days): int
    {
        $keys = array_map(fn (string $date): string => $this->visitorsKey($date), $this->lastDates($days));

        return (int) Redis::pfcount($keys);
    }

    /**
     * Visitors and visits for each date, from Redis while it still has the
     * day, and from daily_stats after that.
     *
     * @param  list<string>  $dates
     * @return array<string, array{visitors: int, views: int}>
     */
    public function countsFor(array $dates): array
    {
        $saved = DailyStat::query()->whereIn('date', $dates)->get()->keyBy(fn (DailyStat $stat): string => $stat->date->format('Y-m-d'));
        $counts = [];

        foreach ($dates as $date) {
            $visitors = (int) Redis::pfcount([$this->visitorsKey($date)]);
            $views = (int) Redis::get($this->viewsKey($date));
            $stat = $saved->get($date);

            $counts[$date] = [
                'visitors' => max($visitors, $stat?->visitors ?? 0),
                'views' => max($views, $stat?->views ?? 0),
            ];
        }

        return $counts;
    }

    /**
     * Copy one day's counts from Redis into daily_stats.
     */
    public function snapshot(string $date): DailyStat
    {
        $counts = $this->countsFor([$date])[$date];

        return DailyStat::query()->updateOrCreate(['date' => $date], $counts);
    }

    /**
     * Today's date in the leaderboard's timezone.
     */
    public function today(): string
    {
        return now(LeaderboardService::DAY_TIMEZONE)->format('Y-m-d');
    }

    /**
     * The last few dates, oldest first, ending today.
     *
     * @return list<string>
     */
    public function lastDates(int $days): array
    {
        $today = Carbon::parse($this->today());

        return array_map(
            fn (int $daysAgo): string => $today->copy()->subDays($daysAgo)->format('Y-m-d'),
            range($days - 1, 0),
        );
    }

    private function visitorsKey(string $date): string
    {
        return "stats:visitors:{$date}";
    }

    private function viewsKey(string $date): string
    {
        return "stats:views:{$date}";
    }
}
