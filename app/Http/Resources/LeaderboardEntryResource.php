<?php

namespace App\Http\Resources;

use App\Services\LeaderboardEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LeaderboardEntry
 */
class LeaderboardEntryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'rank' => $this->rank,
            'username' => $this->username,
            'avatar_url' => $this->avatarUrl,
            'wpm' => $this->wpm,
            'accuracy' => $this->accuracy,
            'achieved_at' => $this->achievedAt->toIso8601String(),
        ];
    }
}
