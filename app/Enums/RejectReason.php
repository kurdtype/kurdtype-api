<?php

namespace App\Enums;

/**
 * Why the server refused a test. The value is stored on the test, and the
 * reader gets the sentence from lang/{locale}/tests.php in their language.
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
     * The explanation in the language of the current request.
     */
    public function message(): string
    {
        return __('tests.reject_reasons.'.$this->value);
    }
}
