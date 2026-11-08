<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'phone_masked' => substr($this->phone, 0, 5).'*****'.substr($this->phone, -3),
            'avatar_url' => $this->avatarUrl(),
            'created_at' => $this->created_at->toIso8601String(),
            'settings' => $this->settings,
        ];
    }
}
