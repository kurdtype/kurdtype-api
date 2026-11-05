<?php

namespace App\Jobs;

use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sends a login code through OTPIQ.
 *
 * The job is encrypted because the plain code would otherwise sit in the jobs
 * and failed_jobs tables. The retry policy lives here rather than in
 * Http::retry() so there is only one place that decides when to send again.
 */
class SendOtpCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * The seconds to wait between attempts.
     *
     * @var array<int, int>
     */
    public array $backoff = [5, 15, 30];

    /**
     * The seconds the job may run before timing out.
     */
    public int $timeout = 20;

    /**
     * Create a new job instance.
     */
    public function __construct(public string $phone, public string $code) {}

    /**
     * Stop retrying while the code is still worth receiving.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(3);
    }

    /**
     * Execute the job.
     *
     * Connection failures and server errors throw, so the queue tries again.
     * A client error will not fix itself, so it fails the job straight away.
     */
    public function handle(): void
    {
        if (config('services.otpiq.pretend') && app()->isLocal()) {
            Log::info("OTP code for {$this->phone}: {$this->code}");

            return;
        }

        $response = Http::baseUrl(config('services.otpiq.url'))
            ->withToken(config('services.otpiq.key'))
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->post('sms', [
                'phoneNumber' => $this->phone,
                'smsType' => 'verification',
                'verificationCode' => $this->code,
                'provider' => 'whatsapp',
            ]);

        if ($response->clientError()) {
            $this->fail(new RuntimeException(
                "OTPIQ refused the message with HTTP {$response->status()}: ".$response->json('message'),
            ));

            return;
        }

        if ($response->serverError()) {
            throw new RuntimeException("OTPIQ failed with HTTP {$response->status()}.");
        }
    }
}
