<?php

namespace App\Http\Resources;

use App\Models\Test;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A result as admins review it.
 *
 * @mixin Test
 */
class AdminTestResource extends JsonResource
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
            'user' => [
                'id' => $this->user_id,
                'username' => $this->user?->username,
            ],
            'duration' => $this->duration_s,
            'wpm' => $this->wpm,
            'raw_wpm' => $this->raw_wpm,
            'accuracy' => $this->accuracy,
            'finished_at' => $this->finished_at->toIso8601String(),
        ];
    }
}
