<?php

namespace App\Services;

use App\Enums\RejectReason;

/**
 * Works out a typing test's result and decides whether to trust it.
 *
 * It only sees the words the server sent, the keystroke log and the clock, and
 * it never takes a score from the browser. It is plain PHP with no database, so
 * a test can hand it a keystroke log and check the answer.
 *
 * Replaying the log rebuilds what ended up on screen, one word at a time. A
 * space always moves on to the next word, so one typo cannot shift every word
 * after it out of line.
 *
 * The counting follows Monkeytype at its default settings, so that the same
 * typing gets the same numbers. Compare with `countChars` in its `strings.ts`
 * and `isCharCorrect` in its `validation.ts` before changing a rule here.
 */
class TestScorer
{
    /**
     * Anything faster than this is not a person.
     */
    public const int MAX_WPM = 300;

    /**
     * How long after the test ends the result may still arrive.
     */
    public const int LATE_GRACE_SECONDS = 3;

    /**
     * How long before the test ends the result may arrive. The clock starts
     * when the start request lands, and a slow network can hold that request
     * back for longer than the finish request. Finishing a little early gains
     * nothing, because WPM always divides by the full test length.
     */
    public const int EARLY_GRACE_SECONDS = 2;

    /**
     * The share of the final text that must be right. Below this the person
     * was not typing the words they were sent.
     */
    public const float MIN_MATCH_RATIO = 0.5;

    /**
     * Below this many gaps there is too little to judge a rhythm by.
     */
    public const int MIN_GAPS_FOR_ROBOT_CHECK = 20;

    /**
     * A gap counts as the same as the usual gap if it is within this share of it.
     */
    public const float SAME_GAP_TOLERANCE = 0.1;

    /**
     * Reject when this share of gaps are the same. People never get close:
     * even very fast typists vary by much more than 10% from key to key.
     */
    public const float ROBOTIC_SHARE_OF_SAME_GAPS = 0.9;

    /**
     * Reject when the two most common gaps between keys make up this share of
     * all gaps. A script alternating two fixed gaps gets through the check
     * above, because the gaps are not close to each other. People spread over
     * many values: simulated typists reached 0.14 on a browser's 1ms clock,
     * 0.54 on an 8ms clock, 0.83 on 16ms and 0.94 on 33ms, while a script
     * scores 1. See TestScorerHonestTypingTest.
     */
    public const float ROBOTIC_SHARE_OF_TWO_GAPS = 0.95;

    /**
     * The most letters and spaces one moment can hold. A key that types two
     * letters sends 2 entries at one time, and a coarse clock can put the next
     * key on the same tick, so 3 is honest. A script sending 3 at a time at a
     * fixed pace still fails the check on two gaps.
     */
    public const int MAX_PRESSES_AT_ONE_TIME = 3;

    /**
     * A test with no key pressed in this many seconds before its end is
     * rejected as AFK. Monkeytype's last five seconds count only typed text,
     * but here Backspace counts too, because the person is clearly present.
     */
    public const int AFK_SECONDS = 5;

    /**
     * How many keys in a row the speed check looks at.
     */
    public const int BURST_KEYS = 20;

    /**
     * The least time BURST_KEYS keys can take: 25ms a key, or 480 WPM. The
     * fastest people reach this for a few letters at most, never for 20.
     */
    public const int MIN_BURST_MILLISECONDS = 500;

    /**
     * The standard length of one "word" in WPM, whatever the real word length.
     */
    private const int CHARACTERS_PER_WORD = 5;

    /**
     * Letters the input still takes past the end of a word and its space.
     */
    private const int MAX_OVERFLOW_LETTERS = 20;

    private const string BACKSPACE = 'Backspace';

    private const string SPACE = ' ';

    /**
     * Characters that some keyboards send for the space bar.
     */
    private const array OTHER_SPACES = [
        "\u{00A0}", "\u{1680}", "\u{2002}", "\u{2003}", "\u{2004}", "\u{2007}", "\u{2008}",
        "\u{2009}", "\u{200A}", "\u{200B}", "\u{202F}", "\u{3000}", "\u{FEFF}",
    ];

    /**
     * Score one finished test.
     *
     * @param  list<string>  $words  The words the server sent.
     * @param  list<array{k: string, t: int}>  $keystrokes  The log: `k` is the key, `t` is milliseconds since the start.
     * @param  int  $elapsedMilliseconds  Server time between the first typed character and finishing.
     */
    public function score(array $words, array $keystrokes, int $durationSeconds, int $elapsedMilliseconds): TestScore
    {
        $servedWords = array_map(mb_str_split(...), $words);
        $typingKeystrokes = $this->typingKeystrokes($keystrokes);
        $inTime = array_filter($typingKeystrokes, fn (array $keystroke): bool => $keystroke['t'] <= $durationSeconds * 1000);

        ['typedWords' => $typedWords, 'correct' => $correctPresses, 'presses' => $presses] = $this->replay($servedWords, $inTime);
        $characters = $this->compare($servedWords, $typedWords);

        $minutes = $durationSeconds / 60;
        $typedCharacters = $characters['matching'] + $characters['incorrect'] + $characters['extra'];
        $wpm = $characters['correct'] / self::CHARACTERS_PER_WORD / $minutes;
        $rawWpm = $typedCharacters / self::CHARACTERS_PER_WORD / $minutes;
        $pressesPerMinute = $presses / self::CHARACTERS_PER_WORD / $minutes;
        $accuracy = $presses > 0 ? $correctPresses / $presses * 100 : 0.0;

        return new TestScore(
            wpm: $this->roundToTwoDecimals($wpm),
            rawWpm: $this->roundToTwoDecimals($rawWpm),
            accuracy: $this->roundToTwoDecimals($accuracy),
            correctChars: $characters['correct'],
            incorrectChars: $characters['incorrect'],
            extraChars: $characters['extra'],
            missedChars: $characters['missed'],
            rejectReason: $this->rejectReason(
                $characters,
                $pressesPerMinute,
                $typingKeystrokes,
                array_column($inTime, 't'),
                $this->burstTimes($inTime),
                $durationSeconds,
                $elapsedMilliseconds,
            ),
        );
    }

    /**
     * Round like Monkeytype's `roundTo2`. PHP's round() lands on the other side
     * of some exact halves, such as 29 of 800 (3.62 instead of 3.63).
     */
    private function roundToTwoDecimals(float $value): float
    {
        return round(($value + PHP_FLOAT_EPSILON) * 100) / 100;
    }

    /**
     * Keep the keys that type or erase, and drop Shift, arrows and the like.
     * Every key that types text is one character, and every kind of space
     * becomes the plain space.
     *
     * @param  list<array{k: string, t: int}>  $keystrokes
     * @return list<array{k: string, t: int}>
     */
    public function typingKeystrokes(array $keystrokes): array
    {
        $typingKeystrokes = array_filter(
            $keystrokes,
            fn (array $keystroke): bool => $keystroke['k'] === self::BACKSPACE || mb_strlen($keystroke['k']) === 1,
        );

        return array_values(array_map(
            fn (array $keystroke): array => [...$keystroke, 'k' => in_array($keystroke['k'], self::OTHER_SPACES, true) ? self::SPACE : $keystroke['k']],
            $typingKeystrokes,
        ));
    }

    /**
     * Press the keys in order and record what they left on screen.
     *
     * A press is correct when it matches the next character of the word and its
     * space. So a space after a wrong word of the right length is correct, and
     * a space after a word that is too short or too long is not. A space on an
     * empty word does nothing and does not count as a press.
     *
     * Backspace is not a press. On an empty word it goes back into the word
     * before it, unless that word was right. A letter past the overflow limit
     * never reaches the screen, so it is not a press either.
     *
     * @param  list<list<string>>  $servedWords
     * @param  array<int, array{k: string, t: int}>  $keystrokes
     * @return array{typedWords: list<list<string>>, correct: int, presses: int}
     */
    private function replay(array $servedWords, array $keystrokes): array
    {
        $typedWords = [[]];
        $correctPresses = 0;
        $presses = 0;

        foreach ($keystrokes as ['k' => $key]) {
            $wordIndex = array_key_last($typedWords);
            $position = count($typedWords[$wordIndex]);

            if ($key === self::BACKSPACE) {
                if ($position > 0) {
                    array_pop($typedWords[$wordIndex]);
                } elseif ($wordIndex > 0 && $typedWords[$wordIndex - 1] !== ($servedWords[$wordIndex - 1] ?? null)) {
                    array_pop($typedWords);
                }

                continue;
            }

            if ($key === self::SPACE && $position === 0) {
                continue;
            }

            $target = $this->targetFor($servedWords, $wordIndex);

            if ($key !== self::SPACE && $position >= count($target) + self::MAX_OVERFLOW_LETTERS) {
                continue;
            }

            $presses++;
            $correctPresses += ($target[$position] ?? null) === $key ? 1 : 0;

            if ($key === self::SPACE) {
                $typedWords[] = [];
            } else {
                $typedWords[$wordIndex][] = $key;
            }
        }

        return ['typedWords' => $typedWords, 'correct' => $correctPresses, 'presses' => $presses];
    }

    /**
     * Compare the final text with the served words, one word at a time.
     *
     * Every word but the last ended with a space, so that space is compared
     * too. The last word may still be in progress when time runs out, so its
     * missing letters do not count.
     *
     * @param  list<list<string>>  $servedWords
     * @param  list<list<string>>  $typedWords
     * @return array{correct: int, matching: int, incorrect: int, extra: int, missed: int}
     */
    private function compare(array $servedWords, array $typedWords): array
    {
        $counts = ['correct' => 0, 'matching' => 0, 'incorrect' => 0, 'extra' => 0, 'missed' => 0];
        $lastWordIndex = array_key_last($typedWords);

        foreach ($typedWords as $wordIndex => $typedWord) {
            $isLastWord = $wordIndex === $lastWordIndex;
            $input = $isLastWord ? $typedWord : [...$typedWord, self::SPACE];
            $wordCounts = $this->countCharacters($input, $this->targetFor($servedWords, $wordIndex), $isLastWord);

            foreach ($wordCounts as $name => $count) {
                $counts[$name] += $count;
            }
        }

        return $counts;
    }

    /**
     * Count one word against its target.
     *
     * `matching` is every character in the right place. `correct` is stricter
     * and is what WPM reads: only a fully correct word earns its characters,
     * along with the last word if it is right so far. One typo costs the word.
     *
     * @param  list<string>  $input
     * @param  list<string>  $target
     * @return array{correct: int, matching: int, incorrect: int, extra: int, missed: int}
     */
    private function countCharacters(array $input, array $target, bool $isLastWord): array
    {
        $counts = ['correct' => 0, 'matching' => 0, 'incorrect' => 0, 'extra' => 0, 'missed' => 0];
        $isCorrect = $input === $target;
        $earnsCharacters = $isCorrect || ($isLastWord && array_slice($target, 0, count($input)) === $input);
        $hasSpace = in_array(self::SPACE, $input, true);

        for ($position = 0; $position < max(count($input), count($target)); $position++) {
            $inputCharacter = $input[$position] ?? null;
            $targetCharacter = $target[$position] ?? null;

            if ($inputCharacter === $targetCharacter) {
                $counts[$targetCharacter === self::SPACE && ! $isCorrect ? 'extra' : 'matching']++;
                $counts['correct'] += $earnsCharacters ? 1 : 0;
            } elseif ($inputCharacter === null) {
                $counts['missed'] += $isLastWord ? 0 : 1;
            } elseif ($targetCharacter === null || ($targetCharacter === self::SPACE && ! $hasSpace)) {
                $counts['extra']++;
            } else {
                $counts['incorrect']++;
            }
        }

        return $counts;
    }

    /**
     * The characters of a served word and the space after it. Past the end of
     * the served words there is nothing to match, so everything is extra.
     *
     * @param  list<list<string>>  $servedWords
     * @return list<string>
     */
    private function targetFor(array $servedWords, int $wordIndex): array
    {
        return isset($servedWords[$wordIndex]) ? [...$servedWords[$wordIndex], self::SPACE] : [];
    }

    /**
     * Return the first check the test fails, or null if it passes them all.
     *
     * The speed limit reads every press, not raw WPM, because raw WPM drops
     * erased letters and typing then erasing must not hide the speed. The
     * timing checks read only the keys that scored.
     * Keys after the deadline never count, so they must not be able to hide a
     * robotic rhythm either.
     *
     * @param  array{correct: int, matching: int, incorrect: int, extra: int, missed: int}  $characters
     * @param  list<array{k: string, t: int}>  $typingKeystrokes  Each key that typed or erased.
     * @param  list<int>  $scoredTimes  When each of those was pressed, for keys within the test.
     * @param  list<int>  $burstTimes  The scored keys that fingers pressed one by one.
     */
    private function rejectReason(array $characters, float $pressesPerMinute, array $typingKeystrokes, array $scoredTimes, array $burstTimes, int $durationSeconds, int $elapsedMilliseconds): ?RejectReason
    {
        return match (true) {
            $elapsedMilliseconds > ($durationSeconds + self::LATE_GRACE_SECONDS) * 1000 => RejectReason::FinishedTooLate,
            $elapsedMilliseconds < ($durationSeconds - self::EARLY_GRACE_SECONDS) * 1000 => RejectReason::FinishedTooEarly,
            $this->isOutOfOrder(array_column($typingKeystrokes, 't')),
            $this->hasCrowdedMoment($typingKeystrokes),
            $this->hasImpossibleBurst($burstTimes) => RejectReason::ImpossibleTiming,
            $this->doesNotMatch($characters) => RejectReason::WordsMismatch,
            $pressesPerMinute > self::MAX_WPM => RejectReason::WpmTooHigh,
            $this->looksRobotic($scoredTimes), $this->isBuiltFromTwoGaps($burstTimes) => RejectReason::RoboticTiming,
            $this->wentAfk($scoredTimes, $durationSeconds) => RejectReason::Afk,
            default => null,
        };
    }

    /**
     * A real log only moves forward in time.
     *
     * @param  list<int>  $times
     */
    private function isOutOfOrder(array $times): bool
    {
        $sortedTimes = $times;
        sort($sortedTimes);

        return $times !== $sortedTimes;
    }

    /**
     * Check whether too many letters and spaces landed on one millisecond.
     * Ctrl+Backspace sends many Backspaces at once, so they do not count.
     *
     * @param  list<array{k: string, t: int}>  $typingKeystrokes
     */
    private function hasCrowdedMoment(array $typingKeystrokes): bool
    {
        $presses = array_filter($typingKeystrokes, fn (array $keystroke): bool => $keystroke['k'] !== self::BACKSPACE);

        return $presses !== [] && max(array_count_values(array_column($presses, 't'))) > self::MAX_PRESSES_AT_ONE_TIME;
    }

    /**
     * The times of keys that fingers must press one by one. Ctrl+Backspace is
     * sent as many Backspaces at once, and a held key repeats by itself, so
     * neither counts. Every key that differs from the one before it still does,
     * so a cheat can only hide real double letters here.
     *
     * @param  array<int, array{k: string, t: int}>  $keystrokes
     * @return list<int>
     */
    private function burstTimes(array $keystrokes): array
    {
        $times = [];
        $previousKey = null;

        foreach ($keystrokes as ['k' => $key, 't' => $time]) {
            if ($key !== self::BACKSPACE && $key !== $previousKey) {
                $times[] = $time;
            }

            $previousKey = $key;
        }

        return $times;
    }

    /**
     * Check whether any run of keys came faster than fingers can move.
     *
     * @param  list<int>  $times
     */
    private function hasImpossibleBurst(array $times): bool
    {
        for ($index = self::BURST_KEYS; $index < count($times); $index++) {
            if ($times[$index] - $times[$index - self::BURST_KEYS] < self::MIN_BURST_MILLISECONDS) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether too little of the final text matches the served words. A
     * skipped letter counts against the match as much as a wrong one. A test
     * that earned no characters fails this too, so it never counts as completed.
     *
     * @param  array{correct: int, matching: int, incorrect: int, extra: int, missed: int}  $characters
     */
    private function doesNotMatch(array $characters): bool
    {
        $compared = $characters['matching'] + $characters['incorrect'] + $characters['extra'] + $characters['missed'];

        return $characters['correct'] === 0 || $characters['matching'] / $compared < self::MIN_MATCH_RATIO;
    }

    /**
     * Check whether nearly every gap between keys is the same length.
     *
     * Gaps are compared with the median rather than an average, because one
     * long pause changes an average and would hide an otherwise perfect rhythm.
     *
     * @param  list<int>  $times
     */
    private function looksRobotic(array $times): bool
    {
        $gaps = $this->gaps($times);

        if (count($gaps) < self::MIN_GAPS_FOR_ROBOT_CHECK) {
            return false;
        }

        sort($gaps);
        $medianGap = $gaps[intdiv(count($gaps), 2)];
        $tolerance = $medianGap * self::SAME_GAP_TOLERANCE;
        $sameGaps = array_filter($gaps, fn (int $gap): bool => abs($gap - $medianGap) <= $tolerance);

        return count($sameGaps) / count($gaps) >= self::ROBOTIC_SHARE_OF_SAME_GAPS;
    }

    /**
     * Check whether nearly every gap is one of two exact lengths, however far
     * apart they are. It reads only the keys fingers press one by one, because
     * a held key repeats at one exact rate and Ctrl+Backspace has no gaps.
     *
     * @param  list<int>  $times
     */
    private function isBuiltFromTwoGaps(array $times): bool
    {
        $gaps = $this->gaps($times);

        if (count($gaps) < self::MIN_GAPS_FOR_ROBOT_CHECK) {
            return false;
        }

        $occurrences = array_count_values($gaps);
        rsort($occurrences);

        return array_sum(array_slice($occurrences, 0, 2)) / count($gaps) >= self::ROBOTIC_SHARE_OF_TWO_GAPS;
    }

    /**
     * Check whether the last seconds of the test had no key in them. A pause
     * earlier in the test is fine.
     *
     * @param  list<int>  $scoredTimes
     */
    private function wentAfk(array $scoredTimes, int $durationSeconds): bool
    {
        return $scoredTimes === [] || max($scoredTimes) < ($durationSeconds - self::AFK_SECONDS) * 1000;
    }

    /**
     * The time between each key and the one before it.
     *
     * @param  list<int>  $times
     * @return list<int>
     */
    private function gaps(array $times): array
    {
        $gaps = [];

        for ($index = 1; $index < count($times); $index++) {
            $gaps[] = $times[$index] - $times[$index - 1];
        }

        return $gaps;
    }
}
