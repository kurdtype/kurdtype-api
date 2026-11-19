<?php

return [

    'rejected' => 'This test was not accepted because it did not pass our checks, so it does not count.',

    'reject_reasons' => [
        'finished_too_late' => 'The result arrived too long after the test ended.',
        'finished_too_early' => 'The test was finished before its time was up.',
        'words_mismatch' => 'The typed text does not match the words of the test.',
        'wpm_too_high' => 'This speed is faster than a person can type.',
        'robotic_timing' => 'The keystrokes look automated.',
        'impossible_timing' => 'The keystroke times are not possible.',
        'afk' => 'No key was pressed in the last seconds of the test.',
    ],

];
