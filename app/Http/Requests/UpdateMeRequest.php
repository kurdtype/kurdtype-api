<?php

namespace App\Http\Requests;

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
            $this->merge(['username' => strtr($username, ['ي' => 'ی', 'ك' => 'ک'])]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => [
                'required',
                'string',
                'regex:/^[\x{0600}-\x{06FF}A-Za-z0-9_]{3,20}\z/u',
                Rule::unique('users', 'username')->ignore($this->user()),
            ],
        ];
    }
}
