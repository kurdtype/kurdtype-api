<?php

namespace App\Models;

use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use Database\Factories\VerificationCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['destination', 'channel', 'purpose', 'code_hash', 'attempts', 'expires_at', 'consumed_at', 'ip'])]
#[Hidden(['code_hash'])]
class VerificationCode extends Model
{
    /** @use HasFactory<VerificationCodeFactory> */
    use HasFactory, MassPrunable;

    /**
     * How long a code works for. Email can be slow to arrive, so this is
     * longer than a WhatsApp message would need.
     */
    public const int TTL_SECONDS = 600;

    public const int RESEND_AFTER_SECONDS = 60;

    /**
     * Wrong tries allowed on one code before a new one is needed.
     */
    public const int MAX_ATTEMPTS = 5;

    /**
     * Wrong tries allowed on one address, over all its codes, in a day. After
     * that the address is locked until the day is over.
     */
    public const int MAX_FAILURES_PER_DAY = 20;

    public const int MAX_SENDS_PER_IP_PER_HOUR = 200;

    /**
     * Codes the whole site may send in an hour. Past this, someone is draining
     * the OTPIQ or Resend credit, so sending stops and an error is logged.
     */
    public const int MAX_SENDS_PER_HOUR = 300;

    /**
     * Days a code is kept after it is created, then it is deleted.
     */
    public const int KEEP_DAYS = 7;

    public const string PHONE_PATTERN = '/^9647[0-9]{9}\z/';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => CodeChannel::class,
            'purpose' => CodePurpose::class,
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    /**
     * Codes old enough to delete. They hold an address and an IP, which are
     * not kept longer than needed.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
