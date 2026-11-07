<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['phone', 'username', 'avatar_path', 'settings', 'phone_verified_at'])]
#[Hidden(['phone'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'settings' => '{"language":"ckb","duration":30,"theme":"dark","font_size":28,"sound":false,"caret":"line"}',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    /**
     * Swap Arabic letters for their Kurdish forms, so that two spellings of one
     * name count as the same username.
     */
    public static function normalizeUsername(string $username): string
    {
        return strtr($username, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک']);
    }

    /**
     * The public address of the profile picture, or null without one.
     */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path === null ? null : Storage::disk('public')->url($this->avatar_path);
    }

    /**
     * Get the typing tests this user has started.
     *
     * @return HasMany<Test, $this>
     */
    public function tests(): HasMany
    {
        return $this->hasMany(Test::class);
    }

    /**
     * Get the best completed test for each duration the user has finished.
     *
     * Two tests can tie on WPM, and the earlier one keeps the title because a
     * later test has to beat a best, not match it.
     *
     * @return Collection<int, Test>
     */
    public function personalBests(): Collection
    {
        return collect(Test::DURATIONS)
            ->map(fn (int $duration): ?Test => $this->tests()
                ->completed()
                ->where('duration_s', $duration)
                ->orderByDesc('wpm')
                ->orderBy('finished_at')
                ->first(['id', 'duration_s', 'wpm', 'accuracy', 'finished_at']))
            ->filter()
            ->values();
    }
}
