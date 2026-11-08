<?php

namespace App\Services;

use App\Enums\TestStatus;
use App\Exceptions\TestAlreadyFinished;
use App\Exceptions\TestExpired;
use App\Models\Test;
use Illuminate\Support\Facades\DB;

/**
 * Starts a test's clock when the person types their first character.
 */
class TestStarter
{
    /**
     * Start the clock once. Starting it again changes nothing, so a browser can
     * safely retry and can never move the start time to gain seconds. Words
     * left waiting too long cannot be started, so nobody can study them first.
     *
     * @throws TestAlreadyFinished
     * @throws TestExpired
     */
    public function start(Test $test): Test
    {
        return DB::transaction(function () use ($test): Test {
            $lockedTest = Test::query()->lockForUpdate()->findOrFail($test->getKey());

            if ($lockedTest->hasExpiredUnstarted()) {
                throw new TestExpired;
            }

            if ($lockedTest->status === TestStatus::Ready) {
                $lockedTest->update(['status' => TestStatus::Started, 'started_at' => now()]);
            } elseif ($lockedTest->status !== TestStatus::Started) {
                throw new TestAlreadyFinished;
            }

            return $lockedTest;
        });
    }
}
