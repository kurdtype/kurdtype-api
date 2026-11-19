<?php

namespace App\Services;

use App\Exceptions\OtpDeliveryRefused;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;

/**
 * Sends the code over WhatsApp through OTPIQ.
 *
 * It makes one attempt and leaves retrying to SendVerificationCode, so only one place
 * decides when to send again. OTPIQ has no idempotency key, so a retry here
 * could not be told apart from a second message.
 */
class OtpiqOtpSender implements OtpSender
{
    /**
     * Send the login code.
     *
     * @throws OtpDeliveryRefused when OTPIQ rejects the message and retrying cannot help
     * @throws RuntimeException when OTPIQ has a server error
     */
    public function send(string $phone, #[SensitiveParameter] string $code): void
    {
        $response = Http::baseUrl(config('services.otpiq.url'))
            ->withToken(config('services.otpiq.key'))
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->post('sms', [
                'phoneNumber' => $phone,
                'smsType' => 'verification',
                'verificationCode' => $code,
                'provider' => 'whatsapp',
            ]);

        if ($response->clientError()) {
            $reason = $response->json('error') ?? $response->json('message');

            throw new OtpDeliveryRefused(
                "OTPIQ refused the message with HTTP {$response->status()}: "
                    .(is_string($reason) ? $reason : 'no reason given'),
            );
        }

        if ($response->serverError()) {
            throw new RuntimeException("OTPIQ failed with HTTP {$response->status()}.");
        }
    }
}
