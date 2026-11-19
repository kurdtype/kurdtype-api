<?php

namespace App\Models;

use App\Enums\RejectReason;
use App\Enums\TestStatus;
use Database\Factories\TestFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[DateFormat('Y-m-d H:i:s.v')]
#[Fillable([
    'duration_s', 'words', 'status', 'started_at', 'finished_at', 'wpm', 'raw_wpm', 'accuracy',
    'correct_chars', 'incorrect_chars', 'extra_chars', 'missed_chars', 'keystrokes', 'reject_reason',
    'rank_at_finish',
])]
#[Hidden(['keystrokes'])]
class Test extends Model
{
    /** @use HasFactory<TestFactory> */
    use HasFactory, HasUlids;

    /**
     * The test lengths in seconds, as the contract defines them.
     *
     * @var list<int>
     */
    public const array DURATIONS = [15, 30, 60, 120];

    /**
     * Words to serve per second of test: enough that someone typing at the
     * 300 WPM limit never runs out.
     */
    public const int WORDS_PER_SECOND = 5;

    /**
     * How long served words stay usable before the first typed character.
     */
    public const int UNSTARTED_EXPIRY_MINUTES = 10;

    /**
     * The columns a Result needs. History leaves out `words` and `keystrokes`
     * because a page of 20 tests would otherwise load thousands of keystrokes.
     *
     * @var list<string>
     */
    public const array RESULT_COLUMNS = [
        'id', 'duration_s', 'status', 'wpm', 'raw_wpm', 'accuracy',
        'correct_chars', 'incorrect_chars', 'reject_reason', 'finished_at',
    ];

    /**
     * Whether this is the user's best for its duration. It is worked out for
     * each response rather than stored, so it is a property and not a column.
     */
    public bool $isPersonalBest = false;

    /**
     * The user's all-time rank at this test's length, set when the test
     * finishes. Null outside the top 50, and always null in history.
     */
    public ?int $leaderboardRank = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_s' => 'integer',
            'words' => 'array',
            'status' => TestStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'wpm' => 'float',
            'raw_wpm' => 'float',
            'accuracy' => 'float',
            'correct_chars' => 'integer',
            'incorrect_chars' => 'integer',
            'extra_chars' => 'integer',
            'missed_chars' => 'integer',
            'keystrokes' => 'array',
            'reject_reason' => RejectReason::class,
            'rank_at_finish' => 'integer',
        ];
    }

    /**
     * Whether this test waited too long for its first typed character.
     */
    public function hasExpiredUnstarted(): bool
    {
        return $this->status === TestStatus::Ready
            && $this->created_at->copy()->addMinutes(self::UNSTARTED_EXPIRY_MINUTES)->isPast();
    }

    /**
     * Get the user who took the test.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Keep only tests that passed every check.
     *
     * @param  Builder<Test>  $query
     */
    #[Scope]
    protected function completed(Builder $query): void
    {
        $query->where('status', TestStatus::Completed);
    }
}
