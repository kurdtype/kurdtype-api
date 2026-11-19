<?php

namespace App\Models;

use App\Enums\CodeChannel;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['phone', 'email', 'password', 'username', 'username_changed_at', 'avatar_path', 'settings', 'phone_verified_at', 'email_verified_at'])]
#[Hidden(['phone', 'email', 'password'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, MassPrunable, Notifiable;

    /**
     * Hours an account may stay unconfirmed before it is deleted.
     */
    public const int UNVERIFIED_HOURS = 24;

    /**
     * Days between two username changes.
     */
    public const int USERNAME_CHANGE_DAYS = 30;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'settings' => '{"language":"ckb","duration":30,"theme":"dark","font_size":28,"sound":true,"caret":"line"}',
        'is_admin' => false,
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
            'email_verified_at' => 'datetime',
            'username_changed_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'settings' => 'array',
        ];
    }

    /**
     * Swap lookalike letters for their Kurdish forms, and Kurdish and Arabic
     * digits for 0-9, so that two spellings of one name count as the same
     * username.
     */
    public static function normalizeUsername(string $username): string
    {
        return strtr($username, [
            'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ھ' => 'ه', 'ٸ' => 'ئ',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }

    /**
     * Find the account an email or phone number belongs to.
     */
    public static function findByAddress(string $address, CodeChannel $channel): ?self
    {
        return static::query()
            ->where($channel === CodeChannel::Email ? 'email' : 'phone', $address)
            ->first();
    }

    /**
     * Whether the account's email or phone has been confirmed with a code.
     * Accounts from before passwords have a confirmed phone.
     */
    public function isVerified(): bool
    {
        return $this->email_verified_at !== null || $this->phone_verified_at !== null;
    }

    /**
     * Mark the address a code was sent to as confirmed.
     */
    public function markAddressVerified(CodeChannel $channel): void
    {
        $column = $channel === CodeChannel::Email ? 'email_verified_at' : 'phone_verified_at';

        if ($this->{$column} === null) {
            $this->{$column} = now();
        }
    }

    /**
     * Whether the account has set a password. Accounts from before passwords
     * have none until they reset it.
     */
    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /**
     * The channel codes for this account go to: its email, or WhatsApp.
     */
    public function codeChannel(): CodeChannel
    {
        return $this->email !== null ? CodeChannel::Email : CodeChannel::Whatsapp;
    }

    /**
     * The email or phone that codes for this account go to.
     */
    public function codeAddress(): string
    {
        return $this->email ?? $this->phone;
    }

    /**
     * Whether the username may change now. Choosing the first one is always
     * allowed; after that, one change per USERNAME_CHANGE_DAYS.
     */
    public function canChangeUsername(): bool
    {
        return $this->username === null
            || $this->username_changed_at === null
            || $this->username_changed_at->lte(now()->subDays(self::USERNAME_CHANGE_DAYS));
    }

    /**
     * When the username can next change, or null when it can change now.
     */
    public function usernameChangeAvailableAt(): ?Carbon
    {
        return $this->canChangeUsername()
            ? null
            : $this->username_changed_at->copy()->addDays(self::USERNAME_CHANGE_DAYS);
    }

    /**
     * Accounts that were never confirmed and have sat for a day.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereNull('email_verified_at')
            ->whereNull('phone_verified_at')
            ->where('updated_at', '<', now()->subHours(self::UNVERIFIED_HOURS));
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
