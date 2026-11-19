<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A new username: 3 to 20 characters from one alphabet, Sorani or Latin,
 * plus digits and underscore, with at least one letter so it can never pass
 * for a phone number at login, and not one of the reserved names.
 *
 * The value must already be normalised with User::normalizeUsername(), so
 * lookalike letters and Kurdish digits have their plain forms. Leaving out
 * every other character, and not mixing alphabets, stops one person's name
 * from looking the same as another's. Uniqueness is checked separately.
 */
class Username implements ValidationRule
{
    /**
     * The Sorani alphabet, then the Latin one, each with 0-9 and underscore.
     */
    private const string PATTERN = '/^(?:[ئابپتجچحخدرڕزژسشعغفڤقکگلڵمنوۆەهیێ0-9_]{3,20}|[A-Za-z0-9_]{3,20})\z/u';

    /**
     * Names that could pass for the site or its staff. Compared without case.
     *
     * @var list<string>
     */
    private const array RESERVED = [
        'admin', 'administrator', 'root', 'system', 'support', 'help', 'staff',
        'moderator', 'mod', 'official', 'kurdtype', 'api', 'null', 'undefined',
        'guest', 'anonymous', 'ئەدمین', 'بەڕێوەبەر', 'کوردتایپ', 'پشتگیری',
    ];

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value) !== 1 || preg_match('/\pL/u', $value) !== 1) {
            $fail('validation.custom.username.regex')->translate();

            return;
        }

        $lowercase = mb_strtolower($value);

        if (in_array($lowercase, self::RESERVED, true)
            || str_contains($lowercase, 'kurdtype')
            || str_contains($lowercase, 'کوردتایپ')) {
            $fail('validation.custom.username.reserved')->translate();
        }
    }
}
