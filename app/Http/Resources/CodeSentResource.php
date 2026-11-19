<?php

namespace App\Http\Resources;

use App\Enums\CodeChannel;
use App\Models\VerificationCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CodeChannel
 */
class CodeSentResource extends JsonResource
{
    /**
     * The contract has no `data` wrapper around this response.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * Create a new resource instance for the channel the code went to.
     */
    public function __construct(CodeChannel $channel)
    {
        parent::__construct($channel);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'message' => __('auth.code_sent.'.$this->resource->value),
            'channel' => $this->resource->value,
            'expires_in' => VerificationCode::TTL_SECONDS,
            'resend_after' => VerificationCode::RESEND_AFTER_SECONDS,
        ];
    }
}
