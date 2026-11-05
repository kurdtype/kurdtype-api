<?php

namespace App\Jobs;

use App\Exceptions\OtpDeliveryRefused;
use App\Services\OtpSender;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use SensitiveParameter;

/**
 * Delivers a login code in the background.
 *
 * The job is encrypted because the plain code would otherwise sit in the jobs
 * and failed_jobs tables.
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
    public function __construct(public string $phone, #[SensitiveParameter] public string $code) {}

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
     * A refused message will not fix itself, so it fails the job straight away.
     * It is reported as well, because failing a job writes nothing to the log,
     * and running out of OTPIQ credit would otherwise go unnoticed.
     */
    public function handle(OtpSender $otpSender): void
    {
        try {
            $otpSender->send($this->phone, $this->code);
        } catch (OtpDeliveryRefused $exception) {
            report($exception);
            $this->fail($exception);
        }
    }
}
