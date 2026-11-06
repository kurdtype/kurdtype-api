<?php

namespace App\Http\Resources;

use App\Models\Test;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Test
 */
class ResultResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * `rank` stays null until the leaderboard exists in Phase 3.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'duration' => $this->duration_s,
            'status' => $this->status,
            'wpm' => $this->wpm,
            'raw_wpm' => $this->raw_wpm,
            'accuracy' => $this->accuracy,
            'correct_chars' => $this->correct_chars,
            'incorrect_chars' => $this->incorrect_chars,
            'is_personal_best' => $this->isPersonalBest,
            'rank' => null,
            'reject_reason' => $this->reject_reason?->message(),
            'finished_at' => $this->finished_at->toIso8601String(),
        ];
    }
}
