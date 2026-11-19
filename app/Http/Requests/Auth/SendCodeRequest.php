<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\ChecksTurnstile;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Asking for a new sign-up code, or for a password reset code.
 */
class SendCodeRequest extends AddressRequest
{
    use ChecksTurnstile;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->addressRules(),
            'turnstile_token' => $this->turnstileRules(),
        ];
    }
}
