<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use SensitiveParameter;

/**
 * Writes the code to the log, so local development costs nothing and never
 * messages a real number. AppServiceProvider only binds this in `local`.
 */
class LogOtpSender implements OtpSender
{
    /**
     * Log the login code.
     */
    public function send(string $phone, #[SensitiveParameter] string $code): void
    {
        Log::info("OTP code for {$phone}: {$code}");
    }
}
