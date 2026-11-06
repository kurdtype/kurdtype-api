<?php

namespace App\Http\Resources;

use App\Models\Test;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Test
 */
class PersonalBestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'duration' => $this->duration_s,
            'wpm' => $this->wpm,
            'accuracy' => $this->accuracy,
            'achieved_at' => $this->finished_at->toIso8601String(),
        ];
    }
}
