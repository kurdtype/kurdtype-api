<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Swap Arabic letters for their Kurdish forms before validating, so two
     * spellings of one name count as the same username.
     */
    protected function prepareForValidation(): void
    {
        $username = $this->input('username');

        if (is_string($username)) {
            $this->merge(['username' => User::normalizeUsername($username)]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The ranges are Arabic-script letters and digits only. They leave out
     * invisible characters, the kashida, punctuation and combining marks, which
     * would let one person's name look identical to another's.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => [
                'required',
                'string',
                'regex:/^[\x{0620}-\x{063F}\x{0641}-\x{064A}\x{0660}-\x{0669}\x{0671}-\x{06D3}\x{06D5}\x{06F0}-\x{06F9}A-Za-z0-9_]{3,20}\z/u',
                Rule::unique('users', 'username')->ignore($this->user()),
            ],
        ];
    }
}
