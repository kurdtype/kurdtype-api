<?php

namespace App\Http\Requests\Concerns;

use App\Rules\Turnstile;
use Illuminate\Validation\Validator;

/**
 * Checks the Cloudflare Turnstile token only once every other field passes,
 * so a form with a simple mistake does not cost a call to Cloudflare.
 */
trait ChecksTurnstile
{
    /**
     * The rules for the token itself.
     *
     * @return array<int, string>
     */
    protected function turnstileRules(): array
    {
        return ['required', 'string', 'max:2048'];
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
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                (new Turnstile($this->ip()))->validate(
                    'turnstile_token',
                    $this->input('turnstile_token'),
                    fn (string $message) => $validator->errors()->add('turnstile_token', $message),
                );
            },
        ];
    }
}
