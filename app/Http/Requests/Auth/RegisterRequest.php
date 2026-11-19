<?php

namespace App\Http\Requests\Auth;

use App\Enums\CodeChannel;
use App\Http\Requests\Concerns\ChecksTurnstile;
use App\Models\User;
use App\Rules\Username;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends AddressRequest
{
    use ChecksTurnstile;

    /**
     * The unconfirmed account already holding this address, which a new
     * sign-up takes over.
     */
    private ?User $pendingAccount = null;

    /**
     * Normalise the email and the username before validating.
     */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $username = $this->input('username');

        if (is_string($username)) {
            $this->merge(['username' => User::normalizeUsername($username)]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * An address is taken only by a confirmed account. An unconfirmed one
     * gives way, so nobody can hold an email or number they do not own.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = $this->addressRules();
        $rules['email'][] = Rule::unique('users', 'email')->where(fn ($query) => $query->whereNotNull('email_verified_at'));
        $rules['phone'][] = Rule::unique('users', 'phone')->where(fn ($query) => $query->where(
            fn ($query) => $query->whereNotNull('phone_verified_at')->orWhereNotNull('email_verified_at'),
        ));

        return [
            ...$rules,
            'username' => [
                'required',
                'string',
                new Username,
                Rule::unique('users', 'username')->ignore($this->pendingAccount()?->id),
            ],
            'password' => ['required', 'string', 'max:255', Password::defaults(), 'confirmed'],
            'turnstile_token' => $this->turnstileRules(),
        ];
    }

    /**
     * The unconfirmed account with this email or phone, if there is one.
     */
    public function pendingAccount(): ?User
    {
        if ($this->pendingAccount !== null) {
            return $this->pendingAccount;
        }

        $email = $this->input('email');
        $phone = $this->input('phone');
        $user = match (true) {
            is_string($email) => User::findByAddress($email, CodeChannel::Email),
            is_string($phone) => User::findByAddress($phone, CodeChannel::Whatsapp),
            default => null,
        };

        return $this->pendingAccount = $user?->isVerified() === false ? $user : null;
    }
}
