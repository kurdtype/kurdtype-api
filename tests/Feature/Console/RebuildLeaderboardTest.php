<?php

use App\Models\Test;
use App\Models\User;
use App\Services\LeaderboardService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redis;

it('refills the all-time boards from completed tests after Redis is wiped', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    Test::factory()->for($first)->completed(60.0)->create(['duration_s' => 15]);
    Test::factory()->for($first)->completed(80.0)->create(['duration_s' => 15]);
    Test::factory()->for($second)->completed(70.0)->create(['duration_s' => 60]);
    Test::factory()->for($second)->rejected(500.0)->create(['duration_s' => 15]);
    Test::factory()->for($second)->create(['duration_s' => 15, 'wpm' => 400]);

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(boardWpms('lb:15:all'))->toBe([$first->id => 80.0])
        ->and(boardWpms('lb:60:all'))->toBe([$second->id => 70.0]);
});

it('rebuilds the daily boards in Baghdad days, and only those still alive', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-10 12:00:00');
    $at = fn (string $finishedAt, float $wpm) => Test::factory()->for($user)->completed($wpm)->create(['finished_at' => $finishedAt]);
    $at('2026-11-09 20:59:59', 60.0);
    $at('2026-11-09 21:00:00', 50.0);
    $at('2026-11-07 12:00:00', 40.0);

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(boardWpm('lb:15:day:2026-11-09', $user->id))->toBe(60.0)
        ->and(boardWpm('lb:15:day:2026-11-10', $user->id))->toBe(50.0)
        ->and(Redis::exists('lb:15:day:2026-11-07'))->toBe(0)
        ->and(Redis::ttl('lb:15:day:2026-11-10'))->toBeGreaterThan(172790)->toBeLessThanOrEqual(172800);
});

it('lets the database win over what Redis held', function () {
    $user = User::factory()->create();
    Test::factory()->for($user)->completed(60.0)->create();
    Redis::zadd('lb:15:all', app(LeaderboardService::class)->scoreFor(999.0, now()), (string) $user->id);
    Redis::zadd('lb:15:all', app(LeaderboardService::class)->scoreFor(500.0, now()), '999999');

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(boardWpms('lb:15:all'))->toBe([$user->id => 60.0]);
});

it('keeps scores of users who have no Redis entry and adds them to those who do', function () {
    $alreadyThere = User::factory()->create();
    $missing = User::factory()->create();
    rankUser($alreadyThere, 70.0);
    Test::factory()->for($missing)->completed(90.0)->create();

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(boardWpms('lb:15:all'))->toBe([$missing->id => 90.0, $alreadyThere->id => 70.0]);
});

it('leaves out people without a username', function () {
    Test::factory()->for(User::factory()->withoutUsername())->completed()->create();

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(Redis::exists('lb:15:all'))->toBe(0);
});

it('ranks whoever reached a tied speed first above the others after a rebuild', function () {
    $early = User::factory()->create();
    $late = User::factory()->create();
    Test::factory()->for($late)->completed(80.0)->create(['finished_at' => '2026-11-05 12:05:00']);
    Test::factory()->for($early)->completed(80.0)->create(['finished_at' => '2026-11-05 12:10:00']);
    Test::factory()->for($early)->completed(80.0)->create(['finished_at' => '2026-11-05 12:00:00']);

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(array_keys(boardWpms('lb:15:all')))->toBe([$early->id, $late->id]);
});
