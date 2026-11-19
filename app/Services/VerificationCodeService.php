<?php

namespace App\Services;

use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use App\Jobs\SendVerificationCode;
use App\Models\VerificationCode;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use SensitiveParameter;

/**
 * Sends and checks the 6-digit codes that confirm an address or reset a
 * password.
 *
 * Only a hash of each code is stored. One address has one live code per
 * purpose: sending a new one retires the old one.
 */
class VerificationCodeService
{
    /**
     * A hash checked when there is no code, so a missing code takes as long
     * to refuse as a wrong one and the timing gives nothing away.
     */
    private const string DUMMY_HASH = '$2y$12$DM1SBxJDTH/Hy9EFPQSsR.e7zl50RDZY/79wjyWf/r060fVTvqKd2';

    /**
     * Create a code, store its hash and queue it for delivery.
     *
     * Three limits apply here rather than on the route, because they count
     * codes actually sent: a request that sends nothing must not use up the
     * allowance of everyone sharing an IP.
     *
     * @throws ThrottleRequestsException when the address is locked, or the IP or the whole site has sent too many codes
     */
    public function send(string $destination, CodeChannel $channel, CodePurpose $purpose, string $ip): void
    {
        $this->ensureNotLocked($destination);

        $ipKey = 'codes-sent-per-ip:'.$this->ipBucket($ip);
        $siteKey = 'codes-sent-site';

        if (RateLimiter::tooManyAttempts($ipKey, VerificationCode::MAX_SENDS_PER_IP_PER_HOUR)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($ipKey)]);
        }

        if (RateLimiter::tooManyAttempts($siteKey, VerificationCode::MAX_SENDS_PER_HOUR)) {
            Log::error('The site hit its limit of '.VerificationCode::MAX_SENDS_PER_HOUR.' codes an hour. Someone may be draining the OTPIQ or Resend credit.');

            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($siteKey)]);
        }

        RateLimiter::hit($ipKey, 3600);
        RateLimiter::hit($siteKey, 3600);

        $code = sprintf('%06d', random_int(0, 999999));
        $codeHash = Hash::make($code);

        DB::transaction(function () use ($destination, $channel, $purpose, $ip, $codeHash): void {
            $this->retireCodes($destination, $purpose);

            VerificationCode::query()->create([
                'destination' => $destination,
                'channel' => $channel,
                'purpose' => $purpose,
                'code_hash' => $codeHash,
                'expires_at' => now()->addSeconds(VerificationCode::TTL_SECONDS),
                'ip' => $ip,
            ]);
        }, attempts: 3);

        SendVerificationCode::dispatch($destination, $channel, $purpose, $code, App::getLocale());
    }

    /**
     * Check a code, and use it up if it is right.
     *
     * The row is locked while it is checked, so parallel guesses cannot get
     * past the limit of wrong tries.
     *
     * @throws ThrottleRequestsException when the address has had too many wrong tries today
     */
    public function check(string $destination, CodePurpose $purpose, #[SensitiveParameter] string $code): bool
    {
        $this->ensureNotLocked($destination);

        $isRight = DB::transaction(function () use ($destination, $purpose, $code): bool {
            $verificationCode = VerificationCode::query()
                ->where('destination', $destination)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($verificationCode === null
                || $verificationCode->expires_at->isPast()
                || $verificationCode->attempts >= VerificationCode::MAX_ATTEMPTS) {
                Hash::check($code, self::DUMMY_HASH);

                return false;
            }

            if (! Hash::check($code, $verificationCode->code_hash)) {
                $verificationCode->increment('attempts');

                return false;
            }

            $this->retireCodes($destination, $purpose);

            return true;
        });

        if (! $isRight) {
            RateLimiter::hit($this->failuresKey($destination), 86400);
        }

        return $isRight;
    }

    /**
     * Refuse an address that has had too many wrong codes in the last day.
     *
     * @throws ThrottleRequestsException
     */
    private function ensureNotLocked(string $destination): void
    {
        $failuresKey = $this->failuresKey($destination);

        if (RateLimiter::tooManyAttempts($failuresKey, VerificationCode::MAX_FAILURES_PER_DAY)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($failuresKey)]);
        }
    }

    /**
     * The limiter key counting wrong codes for one address.
     */
    private function failuresKey(string $destination): string
    {
        return 'code-failures:'.$destination;
    }

    /**
     * The part of an IP that one person controls. An IPv6 user usually gets a
     * whole /64, so its first four groups count as one address.
     */
    private function ipBucket(string $ip): string
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return $ip;
        }

        $packed = inet_pton($ip);

        return $packed === false ? $ip : bin2hex(substr($packed, 0, 8)).'::/64';
    }

    /**
     * Mark every live code for this address and purpose as used.
     */
    private function retireCodes(string $destination, CodePurpose $purpose): void
    {
        VerificationCode::query()
            ->where('destination', $destination)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }
}
