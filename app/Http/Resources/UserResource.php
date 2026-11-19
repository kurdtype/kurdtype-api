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
            'email_masked' => $this->email === null ? null : self::maskEmail($this->email),
            'phone_masked' => $this->phone === null ? null : substr($this->phone, 0, 5).'*****'.substr($this->phone, -3),
            'has_password' => $this->hasPassword(),
            'is_admin' => $this->is_admin,
            'username_change_available_at' => $this->usernameChangeAvailableAt()?->toIso8601String(),
            'avatar_url' => $this->avatarUrl(),
            'created_at' => $this->created_at->toIso8601String(),
            'settings' => $this->settings,
        ];
    }

    /**
     * Keep the first two letters of the name and the whole domain, so the
     * person recognises their address but a glance at a screen gives it away.
     */
    private static function maskEmail(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 2).'****@'.$domain;
    }
}
