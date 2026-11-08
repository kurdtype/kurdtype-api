<?php

namespace App\Console\Commands;

use App\Services\LeaderboardService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('leaderboard:rebuild')]
#[Description('Refill the Redis leaderboards from the completed tests')]
class RebuildLeaderboard extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LeaderboardService $leaderboard): int
    {
        $this->info("Rebuilt {$leaderboard->rebuild()} leaderboards.");

        return self::SUCCESS;
    }
}
