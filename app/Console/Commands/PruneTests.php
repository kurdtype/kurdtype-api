<?php

namespace App\Console\Commands;

use App\Enums\TestStatus;
use App\Models\Test;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tests:prune')]
#[Description('Delete abandoned tests and clear old keystroke logs')]
class PruneTests extends Command
{
    /**
     * Hours an abandoned test is kept: one that never started, or started and
     * never finished. The longest test is two minutes, so an hour is plenty.
     */
    public const int ABANDONED_HOURS = 1;

    /**
     * Days a rejected test keeps its keystrokes, for a look at why it failed.
     */
    public const int REJECTED_KEYSTROKE_DAYS = 7;

    /**
     * Days a completed test keeps its keystrokes. Its score stays forever.
     */
    public const int COMPLETED_KEYSTROKE_DAYS = 90;

    /**
     * Execute the console command.
     *
     * Keystroke logs are by far the biggest part of a test, so clearing them
     * keeps the database small while every score stays.
     */
    public function handle(): int
    {
        $abandoned = Test::query()
            ->whereIn('status', [TestStatus::Ready, TestStatus::Started])
            ->where('created_at', '<', now()->subHours(self::ABANDONED_HOURS))
            ->delete();

        $rejected = $this->clearKeystrokes(TestStatus::Rejected, self::REJECTED_KEYSTROKE_DAYS);
        $completed = $this->clearKeystrokes(TestStatus::Completed, self::COMPLETED_KEYSTROKE_DAYS);

        $this->info("Deleted {$abandoned} abandoned tests, and cleared the keystrokes of {$rejected} rejected and {$completed} completed tests.");

        return self::SUCCESS;
    }

    /**
     * Empty the keystroke logs of finished tests older than some days.
     */
    private function clearKeystrokes(TestStatus $status, int $days): int
    {
        return Test::query()
            ->where('status', $status)
            ->whereNotNull('keystrokes')
            ->where('finished_at', '<', now()->subDays($days))
            ->update(['keystrokes' => null]);
    }
}
