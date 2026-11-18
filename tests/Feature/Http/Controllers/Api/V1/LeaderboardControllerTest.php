<?php

use App\Enums\TestStatus;
use App\Models\Test;
use App\Models\User;
use App\Services\LeaderboardService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\mock;

it('puts a completed test on the all-time and daily boards', function () {
    $user = User::factory()->create();

    takeTest($user, 10, '2026-11-05 12:00:00')->assertOk()->assertJsonPath('data.rank', 1);

    expect(boardWpm('lb:15:all', $user->id))->toBe(40.0)
        ->and(boardWpm('lb:15:day:2026-11-05', $user->id))->toBe(40.0)
        ->and(Redis::exists('lb:30:all'))->toBe(0);
});

it('only ever raises a score', function () {
    $user = User::factory()->create();

    takeTest($user, 20, '2026-11-05 12:00:00')->assertOk();
    takeTest($user, 10, '2026-11-05 12:01:00')->assertOk();
    expect(boardWpm('lb:15:all', $user->id))->toBe(80.0)
        ->and(boardWpm('lb:15:day:2026-11-05', $user->id))->toBe(80.0);

    takeTest($user, 30, '2026-11-05 12:02:00')->assertOk();
    expect(boardWpm('lb:15:all', $user->id))->toBe(120.0)
        ->and(boardWpm('lb:15:day:2026-11-05', $user->id))->toBe(120.0);
});

it('lets a daily board expire 2 days after its last score', function () {
    takeTest(User::factory()->create())->assertOk();

    expect(Redis::ttl('lb:15:day:2026-11-05'))->toBeGreaterThan(172790)->toBeLessThanOrEqual(172800)
        ->and(Redis::ttl('lb:15:all'))->toBe(-1);
});

it('keeps rejected tests out of Redis', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-05 12:00:00');
    $test = Test::factory()->for($user)->create(['words' => array_fill(0, 10, 'کتێب')]);
    Carbon::setTestNow('2026-11-05 12:00:15');
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => robotKeystrokes(str_repeat('کتێب ', 10))]);

    $response->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rank', null);
    expect(Redis::exists('lb:15:all'))->toBe(0)
        ->and(Redis::exists('lb:15:day:2026-11-05'))->toBe(0);
});

it('leaves Redis alone when saving the result fails', function () {
    $user = User::factory()->create();
    Test::updating(fn (): never => throw new RuntimeException('The database went away.'));

    takeTest($user)->assertInternalServerError();

    expect(Redis::exists('lb:15:all'))->toBe(0);
});

it('still answers with the result when Redis is down', function () {
    Exceptions::fake();
    mock(LeaderboardService::class)->shouldReceive('record')->andThrow(new RedisException('Connection refused'));
    $user = User::factory()->create();

    $response = takeTest($user);

    $response->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.rank', null);
    expect($user->tests()->sole()->status)->toBe(TestStatus::Completed);
    Exceptions::assertReported(RedisException::class);
});

it('fills the rank with the all-time rank at this duration', function () {
    rankUser(User::factory()->create(), 50.0);
    rankUser(User::factory()->create(), 30.0);
    rankUser(User::factory()->create(), 90.0, 30);

    takeTest(User::factory()->create(), 10)->assertOk()->assertJsonPath('data.rank', 2);
});

it('fills the rank on a test that was not the best one', function () {
    $user = User::factory()->create();
    rankUser($user, 90.0);
    rankUser(User::factory()->create(), 50.0);

    takeTest($user, 10)->assertOk()->assertJsonPath('data.rank', 1);
});

it('leaves the rank null outside the top 50', function () {
    User::factory()->count(50)->create()->each(fn (User $user) => rankUser($user, 100.0));

    takeTest(User::factory()->create(), 10)->assertOk()->assertJsonPath('data.rank', null);
});

it('gives the 50th place a rank', function () {
    User::factory()->count(49)->create()->each(fn (User $user) => rankUser($user, 100.0));

    takeTest(User::factory()->create(), 10)->assertOk()->assertJsonPath('data.rank', 50);
});

it('splits the days at midnight in Baghdad, not at midnight UTC', function (string $finishedAtUtc, string $key) {
    $user = User::factory()->create();

    takeTest($user, 10, Carbon::parse($finishedAtUtc)->subSeconds(15)->toDateTimeString())->assertOk();

    expect(boardWpm($key, $user->id))->toBe(40.0);
})->with([
    'the last second of the day in Baghdad' => ['2026-11-05 20:59:59', 'lb:15:day:2026-11-05'],
    'the first second of the next day in Baghdad' => ['2026-11-05 21:00:00', 'lb:15:day:2026-11-06'],
    'after midnight UTC, still the same day in Baghdad' => ['2026-11-06 00:30:00', 'lb:15:day:2026-11-06'],
]);

it('shows the top scores, best first, exactly as the contract says', function () {
    $first = User::factory()->create(['username' => 'ئالوەند']);
    $second = User::factory()->create(['avatar_path' => 'avatars/abc.webp']);
    Carbon::setTestNow('2026-11-05 13:00:00');
    rankUser($second, 70.5);
    rankUser($first, 80.25);

    $response = $this->getJson('/api/v1/leaderboard?duration=15&period=all');

    $response->assertOk()->assertExactJson([
        'data' => [
            [
                'rank' => 1,
                'username' => 'ئالوەند',
                'avatar_url' => null,
                'wpm' => 80.25,
                'accuracy' => 96.5,
                'achieved_at' => '2026-11-05T12:00:00+00:00',
            ],
            [
                'rank' => 2,
                'username' => $second->username,
                'avatar_url' => 'http://localhost/storage/avatars/abc.webp',
                'wpm' => 70.5,
                'accuracy' => 96.5,
                'achieved_at' => '2026-11-05T12:00:00+00:00',
            ],
        ],
        'me' => null,
    ]);
});

it('ranks whoever reached a tied speed first above the others', function () {
    $early = User::factory()->create();
    $late = User::factory()->create();
    Carbon::setTestNow('2026-11-05 13:00:00');
    rankUser($late, 80.0, finishedAt: '2026-11-05 12:05:00');
    rankUser($early, 80.0, finishedAt: '2026-11-05 12:00:00');
    Sanctum::actingAs($late);

    $response = $this->getJson('/api/v1/leaderboard?duration=15&period=all');

    $response->assertOk()
        ->assertJsonPath('data.0.username', $early->username)
        ->assertJsonPath('data.1.username', $late->username)
        ->assertJsonPath('data.1.rank', 2)
        ->assertJsonPath('me.rank', 2);
});

it('keeps the first time when someone ties their own best', function () {
    $user = User::factory()->create();
    $rival = User::factory()->create();
    Carbon::setTestNow('2026-11-05 13:00:00');
    rankUser($user, 80.0, finishedAt: '2026-11-05 12:00:00');
    rankUser($rival, 80.0, finishedAt: '2026-11-05 12:02:00');
    rankUser($user, 80.0, finishedAt: '2026-11-05 12:05:00');

    $response = $this->getJson('/api/v1/leaderboard?duration=15&period=all');

    $response->assertOk()
        ->assertJsonPath('data.0.username', $user->username)
        ->assertJsonPath('data.0.achieved_at', '2026-11-05T12:00:00+00:00')
        ->assertJsonPath('data.1.username', $rival->username);
});

it('shows an empty board', function () {
    $response = $this->getJson('/api/v1/leaderboard?duration=120&period=daily');

    $response->assertOk()->assertExactJson(['data' => [], 'me' => null]);
});

it('keeps each duration on its own board', function () {
    $user = User::factory()->create();
    rankUser($user, 80.0, 60);

    $this->getJson('/api/v1/leaderboard?duration=15&period=all')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/leaderboard?duration=60&period=all')->assertJsonCount(1, 'data');
});

it('shows at most 50 people', function () {
    User::factory()->count(51)->create()->each(fn (User $user, int $index) => rankUser($user, 100.0 + $index));

    $response = $this->getJson('/api/v1/leaderboard?duration=15&period=all');

    $response->assertJsonCount(50, 'data')
        ->assertJsonPath('data.0.wpm', 150)
        ->assertJsonPath('data.49.wpm', 101)
        ->assertJsonPath('data.49.rank', 50);
});

it('shows only today in Baghdad on the daily board', function () {
    $yesterday = User::factory()->create();
    $today = User::factory()->create();
    Carbon::setTestNow('2026-11-05 21:30:00');
    rankUser($yesterday, 90.0, finishedAt: '2026-11-05 20:59:59');
    rankUser($today, 40.0, finishedAt: '2026-11-05 21:00:00');

    $daily = $this->getJson('/api/v1/leaderboard?duration=15&period=daily');
    $allTime = $this->getJson('/api/v1/leaderboard?duration=15&period=all');

    $daily->assertJsonCount(1, 'data')->assertJsonPath('data.0.username', $today->username);
    $allTime->assertJsonCount(2, 'data')->assertJsonPath('data.0.username', $yesterday->username);
});

it('shows the speed, accuracy and time of the test behind each board', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-06 10:00:00');
    Test::factory()->for($user)->completed(95.0)->create(['finished_at' => '2026-11-05 10:00:00', 'accuracy' => 99.0]);
    Test::factory()->for($user)->completed(60.0)->create(['finished_at' => '2026-11-06 09:00:00', 'accuracy' => 91.5]);
    Test::factory()->for($user)->completed(60.0)->create(['finished_at' => '2026-11-06 09:30:00', 'accuracy' => 85.0]);
    Test::factory()->for($user)->rejected(200.0)->create(['finished_at' => '2026-11-06 09:40:00', 'accuracy' => 100.0]);
    app(LeaderboardService::class)->rebuild();

    $daily = $this->getJson('/api/v1/leaderboard?duration=15&period=daily');
    $allTime = $this->getJson('/api/v1/leaderboard?duration=15&period=all');

    $daily->assertJsonPath('data.0.wpm', 60)
        ->assertJsonPath('data.0.accuracy', 91.5)
        ->assertJsonPath('data.0.achieved_at', '2026-11-06T09:00:00+00:00');
    $allTime->assertJsonPath('data.0.wpm', 95)
        ->assertJsonPath('data.0.accuracy', 99)
        ->assertJsonPath('data.0.achieved_at', '2026-11-05T10:00:00+00:00');
});

it('adds the caller\'s own row, even outside the top 50', function () {
    User::factory()->count(50)->create()->each(fn (User $user) => rankUser($user, 100.0));
    $user = User::factory()->create();
    rankUser($user, 40.0);
    $token = $user->createToken('test')->plainTextToken;

    $response = $this->withToken($token)->getJson('/api/v1/leaderboard?duration=15&period=all');

    $response->assertOk()
        ->assertJsonCount(50, 'data')
        ->assertJsonPath('me.rank', 51)
        ->assertJsonPath('me.username', $user->username)
        ->assertJsonPath('me.wpm', 40);
});

it('gives the caller\'s rank on the board that was asked for', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-06 10:00:00');
    rankUser(User::factory()->create(), 90.0, finishedAt: '2026-11-05 10:00:00');
    rankUser($user, 40.0, finishedAt: '2026-11-06 09:00:00');
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/leaderboard?duration=15&period=all')->assertJsonPath('me.rank', 2);
    $this->getJson('/api/v1/leaderboard?duration=15&period=daily')->assertJsonPath('me.rank', 1);
});

it('gives null for someone who is logged in but not on the board', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/leaderboard?duration=15&period=all')->assertOk()->assertJsonPath('me', null);
});

it('treats a bad token as a guest', function () {
    $user = User::factory()->create();
    rankUser($user, 40.0);

    $response = $this->withToken('1|not-a-real-token')->getJson('/api/v1/leaderboard?duration=15&period=all');

    $response->assertOk()->assertJsonPath('me', null)->assertJsonCount(1, 'data');
});

it('keeps phone numbers and tokens out of the board', function () {
    $user = User::factory()->create();
    rankUser($user, 40.0);
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/leaderboard?duration=15&period=all');

    expect($response->getContent())->not->toContain($user->phone)->not->toContain(substr($user->phone, 0, 5))
        ->and(array_keys($response->json('data.0')))->toBe(['rank', 'username', 'avatar_url', 'wpm', 'accuracy', 'achieved_at'])
        ->and(array_keys($response->json('me')))->toBe(['rank', 'username', 'avatar_url', 'wpm', 'accuracy', 'achieved_at']);
});

it('runs the same queries however long the board is', function () {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/leaderboard?duration=15&period=all')->assertOk();

        return count(DB::getQueryLog());
    };

    User::factory()->count(2)->create()->each(fn (User $user) => rankUser($user, 50.0));
    $forTwoPeople = $countQueries();
    User::factory()->count(20)->create()->each(fn (User $user) => rankUser($user, 60.0));

    expect($countQueries())->toBe($forTwoPeople)->toBeLessThanOrEqual(2);
});

it('leaves people without a username off the boards until they choose one', function () {
    $user = User::factory()->withoutUsername()->create();

    takeTest($user, 10, '2026-11-05 12:00:00')->assertOk()->assertJsonPath('data.rank', null);

    expect(Redis::exists('lb:15:all'))->toBe(0);

    $this->patchJson('/api/v1/me', ['username' => 'ئالوەند'])->assertOk();

    expect(boardWpm('lb:15:all', $user->id))->toBe(40.0)
        ->and(boardWpm('lb:15:day:2026-11-05', $user->id))->toBe(40.0);
    $this->getJson('/api/v1/leaderboard?duration=15&period=all')->assertJsonPath('data.0.username', 'ئالوەند');
});

it('does not bring back an old daily score when someone chooses a username', function () {
    $user = User::factory()->withoutUsername()->create();
    takeTest($user, 10, '2026-11-05 12:00:00')->assertOk();

    Carbon::setTestNow('2026-11-06 12:00:00');
    $this->patchJson('/api/v1/me', ['username' => 'ئالوەند'])->assertOk();

    expect(Redis::exists('lb:15:day:2026-11-06'))->toBe(0)
        ->and(Redis::exists('lb:15:day:2026-11-05'))->toBe(0);
});

it('answers 422 for a query outside the contract', function (string $query, string $field) {
    $response = $this->getJson("/api/v1/leaderboard?{$query}");

    $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([
    'no duration' => ['period=all', 'duration'],
    'a duration that does not exist' => ['duration=20&period=all', 'duration'],
    'a duration that is not a number' => ['duration=long&period=all', 'duration'],
    'no period' => ['duration=15', 'period'],
    'a period that does not exist' => ['duration=15&period=weekly', 'period'],
    'a period that is a list' => ['duration=15&period[]=all', 'period'],
]);

it('explains a bad period in the requested language', function (string $language, string $message) {
    $response = $this->withHeader('Accept-Language', $language)->getJson('/api/v1/leaderboard?duration=15&period=weekly');

    $response->assertUnprocessable()->assertJsonPath('errors.period', [$message]);
})->with([
    'English' => ['en', 'The selected period is invalid.'],
    'Kurdish by default' => ['', 'بەهای سەردەم هەڵەیە.'],
]);
