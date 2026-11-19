<?php

namespace App\Http\Requests\Auth;

use App\Enums\CodeChannel;
use App\Models\VerificationCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request naming an account by its email or its phone number, never both.
 */
abstract class AddressRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Compare emails without case or stray spaces.
     */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }
    }

    /**
     * The rules for the email or phone.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function addressRules(): array
    {
        return [
            'email' => ['required_without:phone', 'prohibits:phone', 'nullable', 'string', 'max:255', 'email:rfc'],
            'phone' => ['required_without:email', 'nullable', 'string', 'regex:'.VerificationCode::PHONE_PATTERN],
        ];
    }

    /**
     * Where codes for this address go.
     */
    public function channel(): CodeChannel
    {
        return $this->validated('email') !== null ? CodeChannel::Email : CodeChannel::Whatsapp;
    }

    /**
     * The email or phone that was sent.
     */
    public function address(): string
    {
        return $this->validated('email') ?? $this->validated('phone');
    }
}
