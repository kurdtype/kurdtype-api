<?php

namespace App\Http\Resources;

use App\Models\OtpCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OtpSentResource extends JsonResource
{
    /**
     * The contract has no `data` wrapper around this response.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'message' => __('otp.sent'),
            'expires_in' => OtpCode::TTL_SECONDS,
            'resend_after' => OtpCode::RESEND_AFTER_SECONDS,
        ];
    }
}
