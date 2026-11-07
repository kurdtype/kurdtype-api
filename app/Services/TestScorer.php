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

    private const string BACKSPACE = 'Backspace';

    private const string SPACE = ' ';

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

        ['typedWords' => $typedWords, 'correct' => $correctKeystrokes, 'characters' => $characterKeystrokes] = $this->replay($servedWords, $inTime);
        $characters = $this->compare($servedWords, $typedWords);

        $minutes = $durationSeconds / 60;
        $wpm = $characters['correct'] / self::CHARACTERS_PER_WORD / $minutes;
        $rawWpm = $characterKeystrokes / self::CHARACTERS_PER_WORD / $minutes;
        $accuracy = $characterKeystrokes > 0 ? $correctKeystrokes / $characterKeystrokes * 100 : 0.0;

        return new TestScore(
            wpm: round($wpm, 2),
            rawWpm: round($rawWpm, 2),
            accuracy: round($accuracy, 2),
            correctChars: $characters['correct'],
            incorrectChars: $characters['incorrect'],
            extraChars: $characters['extra'],
            missedChars: $characters['missed'],
            rejectReason: $this->rejectReason(
                $characters,
                $rawWpm,
                array_column($typingKeystrokes, 't'),
                array_column($inTime, 't'),
                $durationSeconds,
                $elapsedMilliseconds,
            ),
        );
    }

    /**
     * Keep the keys that type or erase, and drop Shift, arrows and the like.
     * Every key that types text has a one-letter `event.key`.
     *
     * @param  list<array{k: string, t: int}>  $keystrokes
     * @return list<array{k: string, t: int}>
     */
    public function typingKeystrokes(array $keystrokes): array
    {
        return array_values(array_filter(
            $keystrokes,
            fn (array $keystroke): bool => $keystroke['k'] === self::BACKSPACE || mb_strlen($keystroke['k']) === 1,
        ));
    }

    /**
     * Press the keys in order and record what they left on screen.
     *
     * A space on an empty word does nothing, as in the typing screen, but still
     * counts as a wrong keystroke. Backspace on an empty word goes back into the
     * word before it.
     *
     * @param  list<list<string>>  $servedWords
     * @param  array<int, array{k: string, t: int}>  $keystrokes
     * @return array{typedWords: list<list<string>>, correct: int, characters: int}
     */
    private function replay(array $servedWords, array $keystrokes): array
    {
        $typedWords = [[]];
        $correctKeystrokes = 0;
        $characterKeystrokes = 0;

        foreach ($keystrokes as ['k' => $key]) {
            $wordIndex = array_key_last($typedWords);
            $position = count($typedWords[$wordIndex]);
            $servedWord = $servedWords[$wordIndex] ?? [];

            if ($key === self::BACKSPACE) {
                if ($position > 0) {
                    array_pop($typedWords[$wordIndex]);
                } elseif ($wordIndex > 0) {
                    array_pop($typedWords);
                }

                continue;
            }

            $characterKeystrokes++;

            if ($key === self::SPACE) {
                if ($position > 0) {
                    $correctKeystrokes += $typedWords[$wordIndex] === $servedWord ? 1 : 0;
                    $typedWords[] = [];
                }

                continue;
            }

            $typedWords[$wordIndex][] = $key;
            $correctKeystrokes += ($servedWord[$position] ?? null) === $key ? 1 : 0;
        }

        return ['typedWords' => $typedWords, 'correct' => $correctKeystrokes, 'characters' => $characterKeystrokes];
    }

    /**
     * Compare the final text with the served words, letter by letter.
     *
     * The space after a word counts as correct only if the whole word was
     * right. The last word may still be in progress when time runs out, so its
     * missing letters and its space do not count.
     *
     * @param  list<list<string>>  $servedWords
     * @param  list<list<string>>  $typedWords
     * @return array{correct: int, incorrect: int, extra: int, missed: int}
     */
    private function compare(array $servedWords, array $typedWords): array
    {
        $counts = ['correct' => 0, 'incorrect' => 0, 'extra' => 0, 'missed' => 0];
        $lastWordIndex = array_key_last($typedWords);

        foreach ($typedWords as $wordIndex => $typedWord) {
            $servedWord = $servedWords[$wordIndex] ?? [];

            foreach ($typedWord as $position => $letter) {
                $result = match ($servedWord[$position] ?? null) {
                    null => 'extra',
                    $letter => 'correct',
                    default => 'incorrect',
                };
                $counts[$result]++;
            }

            if ($wordIndex !== $lastWordIndex) {
                $counts[$typedWord === $servedWord ? 'correct' : 'incorrect']++;
                $counts['missed'] += max(0, count($servedWord) - count($typedWord));
            }
        }

        return $counts;
    }

    /**
     * Return the first check the test fails, or null if it passes them all.
     *
     * The speed limit reads raw WPM because it counts every letter pressed, so
     * it is never below WPM. The timing checks read only the keys that scored.
     * Keys after the deadline never count, so they must not be able to hide a
     * robotic rhythm either.
     *
     * @param  array{correct: int, incorrect: int, extra: int, missed: int}  $characters
     * @param  list<int>  $times  When each key that typed or erased was pressed.
     * @param  list<int>  $scoredTimes  The same, for keys pressed within the test.
     */
    private function rejectReason(array $characters, float $rawWpm, array $times, array $scoredTimes, int $durationSeconds, int $elapsedMilliseconds): ?RejectReason
    {
        return match (true) {
            $elapsedMilliseconds > ($durationSeconds + self::LATE_GRACE_SECONDS) * 1000 => RejectReason::FinishedTooLate,
            $elapsedMilliseconds < ($durationSeconds - self::EARLY_GRACE_SECONDS) * 1000 => RejectReason::FinishedTooEarly,
            $this->isOutOfOrder($times), $this->hasImpossibleBurst($scoredTimes) => RejectReason::ImpossibleTiming,
            $this->doesNotMatch($characters) => RejectReason::WordsMismatch,
            $rawWpm > self::MAX_WPM => RejectReason::WpmTooHigh,
            $this->looksRobotic($scoredTimes) => RejectReason::RoboticTiming,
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
     * with nothing typed fails this too, so it never counts as completed.
     *
     * @param  array{correct: int, incorrect: int, extra: int, missed: int}  $characters
     */
    private function doesNotMatch(array $characters): bool
    {
        $compared = $characters['correct'] + $characters['incorrect'] + $characters['extra'] + $characters['missed'];

        return $compared === 0 || $characters['correct'] / $compared < self::MIN_MATCH_RATIO;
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
        $gaps = [];

        for ($index = 1; $index < count($times); $index++) {
            $gaps[] = $times[$index] - $times[$index - 1];
        }

        if (count($gaps) < self::MIN_GAPS_FOR_ROBOT_CHECK) {
            return false;
        }

        sort($gaps);
        $medianGap = $gaps[intdiv(count($gaps), 2)];
        $tolerance = $medianGap * self::SAME_GAP_TOLERANCE;
        $sameGaps = array_filter($gaps, fn (int $gap): bool => abs($gap - $medianGap) <= $tolerance);

        return count($sameGaps) / count($gaps) >= self::ROBOTIC_SHARE_OF_SAME_GAPS;
    }
}
