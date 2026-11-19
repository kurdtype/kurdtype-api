<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A Cloudflare Turnstile token that Cloudflare confirms is real and unused.
 *
 * The connect timeout is generous and a failed connection is tried once more,
 * because a DNS lookup on the server can take 5 seconds when the name is not
 * cached, and that must not cost someone their sign-up.
 *
 * If Cloudflare cannot be reached the check fails, so a form protected by it
 * cannot be flooded while Cloudflare is down. The site sits behind Cloudflare,
 * so it would be down then too.
 */
class Turnstile implements ValidationRule
{
    /**
     * Create a new rule instance.
     */
    public function __construct(private ?string $ip = null) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '' || strlen($value) > 2048) {
            $fail(__('validation.custom.turnstile_token.failed'));

            return;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(8)
                ->timeout(12)
                ->retry(2, 200, fn (\Throwable $exception): bool => $exception instanceof ConnectionException, throw: false)
                ->post(config('services.turnstile.url'), array_filter([
                    'secret' => config('services.turnstile.secret'),
                    'response' => $value,
                    'remoteip' => $this->ip,
                ]));
        } catch (ConnectionException) {
            $fail(__('validation.custom.turnstile_token.failed'));

            return;
        }

        if ($response->json('success') !== true) {
            $fail(__('validation.custom.turnstile_token.failed'));
        }
    }
}
