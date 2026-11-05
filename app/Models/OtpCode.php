<?php

namespace App\Models;

use Database\Factories\OtpCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['phone', 'code_hash', 'attempts', 'expires_at', 'consumed_at', 'ip'])]
#[Hidden(['code_hash'])]
class OtpCode extends Model
{
    /** @use HasFactory<OtpCodeFactory> */
    use HasFactory;

    /**
     * How long a code stays valid.
     */
    public const int TTL_SECONDS = 300;

    /**
     * How long the frontend should wait before offering a new code.
     */
    public const int RESEND_AFTER_SECONDS = 60;

    /**
     * How many wrong tries one code allows.
     */
    public const int MAX_ATTEMPTS = 5;

    /**
     * How many codes one IP can have sent in an hour.
     */
    public const int MAX_SENDS_PER_IP_PER_HOUR = 200;

    /**
     * An Iraqi mobile number as the contract defines it.
     */
    public const string PHONE_PATTERN = '/^9647[0-9]{9}\z/';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
