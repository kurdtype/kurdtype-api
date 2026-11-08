<?php

namespace App\Services;

use App\Enums\RejectReason;

/**
 * Everything TestScorer works out for one finished test.
 */
readonly class TestScore
{
    public function __construct(
        public float $wpm,
        public float $rawWpm,
        public float $accuracy,
        public int $correctChars,
        public int $incorrectChars,
        public int $extraChars,
        public int $missedChars,
        public ?RejectReason $rejectReason,
    ) {}
}
