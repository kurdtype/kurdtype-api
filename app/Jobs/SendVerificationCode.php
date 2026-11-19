<?php

namespace App\Jobs;

use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use App\Exceptions\OtpDeliveryRefused;
use App\Mail\VerificationCodeMail;
use App\Services\OtpSender;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use SensitiveParameter;

/**
 * Delivers a verification code in the background, by email or on WhatsApp.
 *
 * The job is encrypted because the plain code would otherwise sit in the jobs
 * and failed_jobs tables.
 */
class SendVerificationCode implements ShouldBeEncrypted, ShouldQueue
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
    public function __construct(
        public string $destination,
        public CodeChannel $channel,
        public CodePurpose $purpose,
        #[SensitiveParameter] public string $code,
        public string $locale,
    ) {}

    /**
     * Stop retrying while the code is still worth receiving.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(5);
    }

    /**
     * Execute the job.
     *
     * Connection failures and server errors throw, so the queue tries again.
     * A refused WhatsApp message will not fix itself, so it fails the job
     * straight away. It is reported as well, because failing a job writes
     * nothing to the log, and running out of OTPIQ credit would otherwise go
     * unnoticed.
     */
    public function handle(OtpSender $otpSender): void
    {
        if ($this->channel === CodeChannel::Email) {
            Mail::to($this->destination)
                ->locale($this->locale)
                ->send(new VerificationCodeMail($this->code, $this->purpose));

            return;
        }

        try {
            $otpSender->send($this->destination, $this->code);
        } catch (OtpDeliveryRefused $exception) {
            report($exception);
            $this->fail($exception);
        }
    }
}
