<?php

namespace App\Mail;

use App\Enums\CodePurpose;
use App\Models\VerificationCode;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

/**
 * The email carrying a verification code. It is sent from inside the
 * SendVerificationCode job, so it is not queued again here.
 */
class VerificationCodeMail extends Mailable
{
    /**
     * Create a new message instance.
     */
    public function __construct(#[SensitiveParameter] public string $code, public CodePurpose $purpose) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __("mail.{$this->purpose->value}.subject", ['code' => $this->code]),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'mail.verification-code',
            text: 'mail.verification-code-text',
            with: [
                'heading' => __("mail.{$this->purpose->value}.heading"),
                'intro' => __("mail.{$this->purpose->value}.intro"),
                'expiry' => __('mail.expiry', ['minutes' => intdiv(VerificationCode::TTL_SECONDS, 60)]),
                'ignore' => __("mail.{$this->purpose->value}.ignore"),
                'isRightToLeft' => app()->getLocale() === 'ckb',
            ],
        );
    }
}
