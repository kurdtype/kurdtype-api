<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class FinishTestRequest extends FormRequest
{
    /**
     * The most keystrokes one test can send.
     */
    public const int MAX_KEYSTROKES = 5000;

    /**
     * Longer than any key name a browser sends, such as "MediaTrackPrevious".
     */
    public const int MAX_KEY_LENGTH = 32;

    /**
     * Only the person who created the test can finish it. This runs before the
     * rules, so someone else's test answers 403 whatever the body holds.
     */
    public function authorize(): bool
    {
        return $this->user()->can('finish', $this->route('test'));
    }

    /**
     * Refuse any text in place of the list. Laravel skips the `list` rule for a
     * string of spaces, so it would otherwise reach the scorer as a string.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('keystrokes'))) {
            $this->merge(['keystrokes' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The list uses `present` rather than `required` for two reasons. Someone
     * who types nothing sends an empty list, which `required` would refuse.
     * And `required` treats a string of spaces as empty, which would refuse
     * every press of the space bar.
     *
     * The rules for each entry are only added to a list of a valid size.
     * Laravel builds them per entry before it checks anything, so a huge list
     * would keep the server busy for minutes just to be refused.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = ['keystrokes' => ['present', 'list', 'max:'.self::MAX_KEYSTROKES]];
        $keystrokes = $this->input('keystrokes');

        if (! is_array($keystrokes) || ! array_is_list($keystrokes) || count($keystrokes) > self::MAX_KEYSTROKES) {
            return $rules;
        }

        return $rules + [
            'keystrokes.*' => ['required', 'array:k,t'],
            'keystrokes.*.k' => ['present', 'string', 'max:'.self::MAX_KEY_LENGTH],
            'keystrokes.*.t' => ['required', 'integer:strict', 'min:0'],
        ];
    }
}
