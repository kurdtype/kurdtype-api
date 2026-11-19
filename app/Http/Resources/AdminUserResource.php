<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An account as admins see it, with its email and phone in full.
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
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
            'email' => $this->email,
            'phone' => $this->phone,
            'is_verified' => $this->isVerified(),
            'is_admin' => $this->is_admin,
            'has_password' => $this->hasPassword(),
            'tests_completed' => (int) $this->tests_completed,
            'best_wpm' => $this->best_wpm === null ? null : (float) $this->best_wpm,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
