<?php

use App\Models\Test;
use App\Models\User;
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

    expect(Redis::zrevrange('lb:15:all', 0, -1, true))->toBe([$first->id => 80.0])
        ->and(Redis::zrevrange('lb:60:all', 0, -1, true))->toBe([$second->id => 70.0]);
});

it('rebuilds the daily boards in Baghdad days, and only those still alive', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-10 12:00:00');
    $at = fn (string $finishedAt, float $wpm) => Test::factory()->for($user)->completed($wpm)->create(['finished_at' => $finishedAt]);
    $at('2026-11-09 20:59:59', 60.0);
    $at('2026-11-09 21:00:00', 50.0);
    $at('2026-11-07 12:00:00', 40.0);

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(Redis::zscore('lb:15:day:2026-11-09', (string) $user->id))->toBe(60.0)
        ->and(Redis::zscore('lb:15:day:2026-11-10', (string) $user->id))->toBe(50.0)
        ->and(Redis::exists('lb:15:day:2026-11-07'))->toBe(0)
        ->and(Redis::ttl('lb:15:day:2026-11-10'))->toBeGreaterThan(172790)->toBeLessThanOrEqual(172800);
});

it('lets the database win over what Redis held', function () {
    $user = User::factory()->create();
    Test::factory()->for($user)->completed(60.0)->create();
    Redis::zadd('lb:15:all', 999.0, (string) $user->id);
    Redis::zadd('lb:15:all', 500.0, '999999');

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(Redis::zrevrange('lb:15:all', 0, -1, true))->toBe([$user->id => 60.0]);
});

it('keeps scores of users who have no Redis entry and adds them to those who do', function () {
    $alreadyThere = User::factory()->create();
    $missing = User::factory()->create();
    rankUser($alreadyThere, 70.0);
    Test::factory()->for($missing)->completed(90.0)->create();

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(Redis::zrevrange('lb:15:all', 0, -1, true))->toBe([$missing->id => 90.0, $alreadyThere->id => 70.0]);
});

it('leaves out people without a username', function () {
    Test::factory()->for(User::factory()->withoutUsername())->completed()->create();

    $this->artisan('leaderboard:rebuild')->assertSuccessful();

    expect(Redis::exists('lb:15:all'))->toBe(0);
});
