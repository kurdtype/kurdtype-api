<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Totals and personal bests for one user. Only completed tests count.
 *
 * @mixin User
 */
class StatsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $completedTests = $this->tests()->completed();

        return [
            'tests_completed' => $completedTests->count(),
            'seconds_typed' => (int) $completedTests->sum('duration_s'),
            'bests' => PersonalBestResource::collection($this->personalBests()),
        ];
    }
}
