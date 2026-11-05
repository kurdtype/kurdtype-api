<?php

namespace App\Services;

use SensitiveParameter;

interface OtpSender
{
    /**
     * Deliver a login code to a phone.
     */
    public function send(string $phone, #[SensitiveParameter] string $code): void;
}
