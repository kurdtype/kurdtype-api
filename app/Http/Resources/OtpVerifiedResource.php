<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class OtpVerifiedResource extends JsonResource
{
    /**
     * The contract has no `data` wrapper around this response.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * Create a new resource instance.
     */
    public function __construct(User $user, private string $token)
    {
        parent::__construct($user);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->token,
            'user' => UserResource::make($this->resource),
            'is_new' => $this->wasRecentlyCreated,
        ];
    }
}
