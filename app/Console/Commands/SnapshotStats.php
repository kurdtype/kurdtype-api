<?php

namespace App\Console\Commands;

use App\Services\VisitorCounter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('stats:snapshot {--date= : The day to copy, as YYYY-MM-DD. Defaults to yesterday}')]
#[Description('Copy a day\'s visitor counts from Redis into the database')]
class SnapshotStats extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(VisitorCounter $counter): int
    {
        $date = $this->option('date') ?? Carbon::parse($counter->today())->subDay()->format('Y-m-d');

        if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}\z/', $date) !== 1) {
            $this->error('The date must look like 2026-11-19.');

            return self::FAILURE;
        }

        $stat = $counter->snapshot($date);

        $this->info("Saved {$date}: {$stat->visitors} visitors, {$stat->views} visits.");

        return self::SUCCESS;
    }
}
