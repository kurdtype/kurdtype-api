<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * One row of a leaderboard. It holds only what the public may see.
 */
readonly class LeaderboardEntry
{
    public function __construct(
        public int $rank,
        public string $username,
        public ?string $avatarUrl,
        public float $wpm,
        public float $accuracy,
        public Carbon $achievedAt,
    ) {}
}
