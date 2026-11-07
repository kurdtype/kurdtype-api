<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What anyone may see about a user. It is separate from UserResource, which
 * holds the phone and settings that only the user themselves should get.
 *
 * @mixin User
 */
class PublicProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'username' => $this->username,
            'avatar_url' => $this->avatarUrl(),
            'joined_at' => $this->created_at->toIso8601String(),
            'tests_completed' => $this->tests()->completed()->count(),
            'bests' => PersonalBestResource::collection($this->personalBests()),
        ];
    }
}
