<?php

namespace App\Enums;

/**
 * Which board to read: today's, or every test ever.
 */
enum LeaderboardPeriod: string
{
    case Daily = 'daily';
    case All = 'all';
}
