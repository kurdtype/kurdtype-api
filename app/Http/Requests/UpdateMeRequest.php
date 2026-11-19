<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\Username;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
     * Sending the name the user already has changes nothing, so it passes even
     * if it was chosen before the stricter rules.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->isUnchanged()) {
            return ['username' => ['required', 'string']];
        }

        return [
            'username' => [
                'required',
                'string',
                new Username,
                Rule::unique('users', 'username')->ignore($this->user()),
            ],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && ! $this->isUnchanged() && ! $this->user()->canChangeUsername()) {
                    $validator->errors()->add('username', __('validation.custom.username.cooldown'));
                }
            },
        ];
    }

    /**
     * Whether the name sent is the one the user already has.
     */
    public function isUnchanged(): bool
    {
        $username = $this->input('username');

        return is_string($username) && $username === $this->user()->username;
    }
}
