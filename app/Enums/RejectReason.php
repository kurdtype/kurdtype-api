<?php

namespace App\Enums;

/**
 * Why the server refused a test. The value is stored on the test for admins.
 * The person who typed it only gets one general sentence, the same for every
 * reason, so a bot cannot learn which check caught it.
 */
enum RejectReason: string
{
    case FinishedTooLate = 'finished_too_late';
    case FinishedTooEarly = 'finished_too_early';
    case WordsMismatch = 'words_mismatch';
    case WpmTooHigh = 'wpm_too_high';
    case RoboticTiming = 'robotic_timing';
    case ImpossibleTiming = 'impossible_timing';
    case Afk = 'afk';

    /**
     * The exact explanation in the language of the current request. Never
     * sent to the person who typed the test.
     */
    public function message(): string
    {
        return __('tests.reject_reasons.'.$this->value);
    }
}
