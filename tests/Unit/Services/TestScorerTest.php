<?php

use App\Enums\RejectReason;
use App\Services\TestScorer;

it('scores a perfectly typed test', function () {
    $score = (new TestScorer)->score(['کتێب', 'ئاو', 'جوان'], humanKeystrokes('کتێب ئاو جوان'), 15, 15000);

    expect($score->wpm)->toBe(10.4)
        ->and($score->rawWpm)->toBe(10.4)
        ->and($score->accuracy)->toBe(100.0)
        ->and($score->correctChars)->toBe(13)
        ->and($score->incorrectChars)->toBe(0)
        ->and($score->extraChars)->toBe(0)
        ->and($score->missedChars)->toBe(0)
        ->and($score->rejectReason)->toBeNull();
});

it('matches the worked example in the plan: 220 correct characters in 30 seconds is 88 WPM', function () {
    $score = (new TestScorer)->score(array_fill(0, 44, 'کتێب'), humanKeystrokes(str_repeat('کتێب ', 44), 30), 30, 30000);

    expect($score->correctChars)->toBe(220)
        ->and($score->wpm)->toBe(88.0);
});

it('rebuilds the text through Backspace but still counts the wrong key', function () {
    $keystrokes = [
        ['k' => 'ئ', 't' => 100],
        ['k' => 'ب', 't' => 200],
        ['k' => 'Backspace', 't' => 300],
        ['k' => 'ا', 't' => 400],
        ['k' => 'و', 't' => 500],
    ];

    $score = (new TestScorer)->score(['ئاو'], $keystrokes, 15, 15000);

    expect($score->correctChars)->toBe(3)
        ->and($score->incorrectChars)->toBe(0)
        ->and($score->wpm)->toBe(2.4)
        ->and($score->rawWpm)->toBe(3.2)
        ->and($score->accuracy)->toBe(75.0);
});

it('lets Backspace go back into the previous word', function () {
    $keystrokes = [
        ['k' => 'ئ', 't' => 100],
        ['k' => 'ا', 't' => 200],
        ['k' => ' ', 't' => 300],
        ['k' => 'Backspace', 't' => 400],
        ['k' => 'و', 't' => 500],
        ['k' => ' ', 't' => 600],
        ['k' => 'ن', 't' => 700],
    ];

    $score = (new TestScorer)->score(['ئاو', 'نان'], $keystrokes, 15, 15000);

    expect($score->correctChars)->toBe(5)
        ->and($score->incorrectChars)->toBe(0)
        ->and($score->missedChars)->toBe(0);
});

it('ignores Backspace when there is nothing to erase', function () {
    $keystrokes = [
        ['k' => 'Backspace', 't' => 100],
        ['k' => 'ئ', 't' => 200],
    ];

    $score = (new TestScorer)->score(['ئاو'], $keystrokes, 15, 15000);

    expect($score->correctChars)->toBe(1)
        ->and($score->accuracy)->toBe(100.0);
});

it('does not let a typo in one word shift the words after it', function () {
    $score = (new TestScorer)->score(['ئاو', 'نان'], humanKeystrokes('ئبو نان'), 15, 15000);

    expect($score->correctChars)->toBe(5)
        ->and($score->incorrectChars)->toBe(2)
        ->and($score->accuracy)->toBe(71.43);
});

it('counts missed and extra letters but not the letters of the unfinished last word', function () {
    $score = (new TestScorer)->score(['کتێب', 'ئاو', 'نان'], humanKeystrokes('کت ئاوو نا'), 15, 15000);

    expect($score->correctChars)->toBe(7)
        ->and($score->incorrectChars)->toBe(2)
        ->and($score->extraChars)->toBe(1)
        ->and($score->missedChars)->toBe(2);
});

it('does not count a space as right after a wrong word of the right length', function () {
    $score = (new TestScorer)->score(['ئاو', 'نان'], humanKeystrokes('بدر '), 15, 15000);

    expect($score->accuracy)->toBe(0.0);
});

it('counts a space on an empty word as a wrong key that changes nothing', function () {
    $score = (new TestScorer)->score(['ئاو'], humanKeystrokes('  ئاو'), 15, 15000);

    expect($score->correctChars)->toBe(3)
        ->and($score->rawWpm)->toBe(4.0)
        ->and($score->accuracy)->toBe(60.0);
});

it('counts letters typed past the last served word as extra', function () {
    $score = (new TestScorer)->score(['ئاو'], humanKeystrokes('ئاو نان'), 15, 15000);

    expect($score->correctChars)->toBe(4)
        ->and($score->extraChars)->toBe(3);
});

it('ignores keys that do not type, such as Shift', function () {
    $keystrokes = [
        ['k' => 'Shift', 't' => 100],
        ['k' => 'ئ', 't' => 200],
        ['k' => 'ArrowLeft', 't' => 300],
        ['k' => 'ا', 't' => 400],
        ['k' => 'Enter', 't' => 500],
        ['k' => 'و', 't' => 600],
    ];

    $score = (new TestScorer)->score(['ئاو'], $keystrokes, 15, 15000);

    expect($score->correctChars)->toBe(3)
        ->and($score->rawWpm)->toBe(2.4)
        ->and($score->accuracy)->toBe(100.0);
});

it('does not score keys pressed after the time ran out', function () {
    $keystrokes = [
        ['k' => 'ئ', 't' => 14000],
        ['k' => 'ا', 't' => 15000],
        ['k' => 'و', 't' => 15001],
    ];

    $score = (new TestScorer)->score(['ئاو'], $keystrokes, 15, 15000);

    expect($score->correctChars)->toBe(2);
});

it('rejects a result outside the time window', function (int $elapsedMilliseconds, ?RejectReason $reason) {
    $score = (new TestScorer)->score(['کتێب'], humanKeystrokes('کتێب'), 15, $elapsedMilliseconds);

    expect($score->rejectReason)->toBe($reason);
})->with([
    'one millisecond before the early limit' => [12999, RejectReason::FinishedTooEarly],
    'exactly at the early limit' => [13000, null],
    'exactly at the end' => [15000, null],
    'exactly at the end of the grace period' => [18000, null],
    'one millisecond after the grace period' => [18001, RejectReason::FinishedTooLate],
]);

it('rejects a text that does not match the served words', function (string $text) {
    $score = (new TestScorer)->score(['ئاو', 'نان', 'شار'], humanKeystrokes($text), 15, 15000);

    expect($score->rejectReason)->toBe(RejectReason::WordsMismatch);
})->with([
    'another language' => ['hello world again'],
    'other Kurdish words' => ['جوان باران خۆر'],
    'less than half right' => ['ئاو بدر بدر'],
]);

it('rejects a test with nothing typed', function () {
    $score = (new TestScorer)->score(['ئاو'], [], 15, 15000);

    expect($score->rejectReason)->toBe(RejectReason::WordsMismatch)
        ->and($score->wpm)->toBe(0.0)
        ->and($score->accuracy)->toBe(0.0);
});

it('counts skipped letters against the match', function () {
    $score = (new TestScorer)->score(array_fill(0, 40, 'کتێب'), humanKeystrokes(str_repeat('ک ', 40)), 15, 15000);

    expect($score->missedChars)->toBe(120)
        ->and($score->rejectReason)->toBe(RejectReason::WordsMismatch);
});

it('accepts a text with mistakes when most of it is right', function () {
    $score = (new TestScorer)->score(['ئاو', 'نان'], humanKeystrokes('ئاو بدر'), 15, 15000);

    expect($score->rejectReason)->toBeNull();
});

it('allows 300 WPM and rejects anything above it', function (int $repeats, float $wpm, ?RejectReason $reason) {
    $score = (new TestScorer)->score(array_fill(0, 200, 'کتێب'), humanKeystrokes(str_repeat('کتێب ', $repeats)), 15, 15000);

    expect($score->wpm)->toBe($wpm)
        ->and($score->rejectReason)->toBe($reason);
})->with([
    'exactly the limit' => [75, 300.0, null],
    'just over the limit' => [76, 304.0, RejectReason::WpmTooHigh],
    'far over the limit' => [100, 400.0, RejectReason::WpmTooHigh],
]);

it('rejects raw WPM above the limit even when WPM is below it', function () {
    $text = str_repeat('کتێب ', 50).str_repeat('x', 150);

    $score = (new TestScorer)->score(array_fill(0, 50, 'کتێب'), humanKeystrokes($text), 15, 15000);

    expect($score->wpm)->toBe(200.0)
        ->and($score->rawWpm)->toBe(320.0)
        ->and($score->rejectReason)->toBe(RejectReason::WpmTooHigh);
});

it('rejects keystrokes with the same gap between all of them', function () {
    $score = (new TestScorer)->score(array_fill(0, 10, 'کتێب'), robotKeystrokes(str_repeat('کتێب ', 10)), 15, 15000);

    expect($score->rejectReason)->toBe(RejectReason::RoboticTiming);
});

it('rejects keys arriving faster than fingers can move', function (int $firstGap, int $secondGap) {
    $time = 0;
    $keystrokes = [];

    foreach (mb_str_split(str_repeat('کتێب ', 75)) as $index => $key) {
        $time += $index % 2 === 0 ? $firstGap : $secondGap;
        $keystrokes[] = ['k' => $key, 't' => $time];
    }

    $score = (new TestScorer)->score(array_fill(0, 75, 'کتێب'), $keystrokes, 15, 15000);

    expect($score->rejectReason)->toBe(RejectReason::ImpossibleTiming);
})->with([
    'all at the same moment' => [0, 0],
    'nearly all at the same moment' => [0, 1],
    'machine speed with a little jitter' => [3, 4],
]);

it('rejects a burst inside an otherwise believable log', function () {
    $keystrokes = humanKeystrokes(str_repeat('کتێب ', 10));

    foreach (array_keys($keystrokes) as $index) {
        if ($index >= 10 && $index <= 30) {
            $keystrokes[$index]['t'] = $keystrokes[10]['t'] + $index - 10;
        }
    }

    $score = (new TestScorer)->score(array_fill(0, 10, 'کتێب'), $keystrokes, 15, 15000);

    expect($score->rejectReason)->toBe(RejectReason::ImpossibleTiming);
});

it('allows a burst right at the speed limit', function (int $spanMilliseconds, ?RejectReason $reason) {
    $text = str_repeat('کتێب ', 4).'ک';
    $keystrokes = array_map(
        fn (string $key, int $index): array => ['k' => $key, 't' => (int) ($index * ($spanMilliseconds / 20) * ($index % 2 === 0 ? 1 : 1.02))],
        mb_str_split($text),
        array_keys(mb_str_split($text)),
    );
    $keystrokes[20]['t'] = $spanMilliseconds;

    $score = (new TestScorer)->score(array_fill(0, 5, 'کتێب'), $keystrokes, 15, 15000);

    expect($score->rejectReason)->toBe($reason);
})->with([
    '21 keys in 500ms' => [500, null],
    '21 keys in 499ms' => [499, RejectReason::ImpossibleTiming],
]);

it('judges the rhythm only on the keys it scored', function () {
    $keystrokes = robotKeystrokes(str_repeat('کتێب ', 75), 39);
    $junkAfterTheDeadline = array_map(
        fn (int $index): array => ['k' => 'x', 't' => 16000 + $index * $index * 50],
        range(1, 45),
    );

    $score = (new TestScorer)->score(array_fill(0, 75, 'کتێب'), [...$keystrokes, ...$junkAfterTheDeadline], 15, 15000);

    expect($score->rejectReason)->toBe(RejectReason::RoboticTiming);
});

it('rejects gaps that are nearly identical', function () {
    $time = 0;
    $keystrokes = [];

    foreach (mb_str_split(str_repeat('کتێب ', 10)) as $index => $key) {
        $time += $index % 2 === 0 ? 98 : 102;
        $keystrokes[] = ['k' => $key, 't' => $time];
    }

    $score = (new TestScorer)->score(array_fill(0, 10, 'کتێب'), $keystrokes, 15, 15000);

    expect($score->rejectReason)->toBe(RejectReason::RoboticTiming);
});

it('is not fooled by one long pause in a robotic rhythm', function () {
    $keystrokes = robotKeystrokes(str_repeat('کتێب ', 10));

    foreach (array_keys($keystrokes) as $index) {
        $keystrokes[$index]['t'] += $index >= 25 ? 5000 : 0;
    }

    $score = (new TestScorer)->score(array_fill(0, 10, 'کتێب'), $keystrokes, 15, 15000);

    expect($score->rejectReason)->toBe(RejectReason::RoboticTiming);
});

it('leaves a human rhythm alone', function () {
    $score = (new TestScorer)->score(array_fill(0, 10, 'کتێب'), humanKeystrokes(str_repeat('کتێب ', 10)), 15, 15000);

    expect($score->rejectReason)->toBeNull();
});

it('does not judge the rhythm of a very short log', function () {
    $score = (new TestScorer)->score(['کتێب', 'ئاو'], robotKeystrokes('کتێب ئاو'), 15, 15000);

    expect($score->rejectReason)->toBeNull();
});

it('rejects a log that goes back in time', function () {
    $keystrokes = [
        ['k' => 'ئ', 't' => 300],
        ['k' => 'ا', 't' => 100],
        ['k' => 'و', 't' => 200],
    ];

    $score = (new TestScorer)->score(['ئاو'], $keystrokes, 15, 15000);

    expect($score->rejectReason)->toBe(RejectReason::ImpossibleTiming);
});

it('still works out the numbers for a rejected test', function () {
    $score = (new TestScorer)->score(['کتێب'], humanKeystrokes('کتێب'), 15, 2000);

    expect($score->rejectReason)->toBe(RejectReason::FinishedTooEarly)
        ->and($score->wpm)->toBe(3.2);
});
