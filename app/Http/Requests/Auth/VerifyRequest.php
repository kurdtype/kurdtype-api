<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;

class VerifyRequest extends AddressRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->addressRules(),
            'code' => ['required', 'string', 'regex:/^[0-9]{6}\z/'],
        ];
    }
}
