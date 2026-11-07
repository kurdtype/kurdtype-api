<?php

use App\Enums\LeaderboardPeriod;
use App\Events\LeaderboardUpdated;
use App\Models\Test;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

it('announces both boards when a new score enters their top 50', function () {
    $user = User::factory()->create();
    Event::fake([LeaderboardUpdated::class]);

    takeTest($user, 10, duration: 30)->assertOk();

    Event::assertDispatchedTimes(LeaderboardUpdated::class, 2);
    Event::assertDispatched(LeaderboardUpdated::class, fn (LeaderboardUpdated $event): bool => $event->duration === 30 && $event->period === LeaderboardPeriod::All);
    Event::assertDispatched(LeaderboardUpdated::class, fn (LeaderboardUpdated $event): bool => $event->duration === 30 && $event->period === LeaderboardPeriod::Daily);
});

it('stays quiet when a test does not beat the user\'s best', function () {
    $user = User::factory()->create();
    takeTest($user, 20)->assertOk();
    Event::fake([LeaderboardUpdated::class]);

    takeTest($user, 10, '2026-11-05 12:01:00')->assertOk();

    Event::assertNotDispatched(LeaderboardUpdated::class);
});

it('stays quiet when a test only ties the user\'s best', function () {
    $user = User::factory()->create();
    takeTest($user, 10)->assertOk();
    Event::fake([LeaderboardUpdated::class]);

    takeTest($user, 10, '2026-11-05 12:01:00')->assertOk();

    Event::assertNotDispatched(LeaderboardUpdated::class);
});

it('announces only the daily board when a score beats today but not all time', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-05 12:00:00');
    rankUser($user, 90.0, finishedAt: '2026-11-04 12:00:00');
    Event::fake([LeaderboardUpdated::class]);

    takeTest($user, 10)->assertOk();

    Event::assertDispatchedTimes(LeaderboardUpdated::class, 1);
    Event::assertDispatched(LeaderboardUpdated::class, fn (LeaderboardUpdated $event): bool => $event->period === LeaderboardPeriod::Daily);
});

it('stays quiet when a new score lands outside the top 50', function () {
    User::factory()->count(50)->create()->each(fn (User $user) => rankUser($user, 100.0));
    Event::fake([LeaderboardUpdated::class]);

    takeTest(User::factory()->create(), 10)->assertOk();

    Event::assertNotDispatched(LeaderboardUpdated::class);
});

it('announces a score that takes 50th place', function () {
    User::factory()->count(49)->create()->each(fn (User $user) => rankUser($user, 100.0));
    Event::fake([LeaderboardUpdated::class]);

    takeTest(User::factory()->create(), 10)->assertOk();

    Event::assertDispatchedTimes(LeaderboardUpdated::class, 2);
});

it('stays quiet for a rejected test', function () {
    Event::fake([LeaderboardUpdated::class]);
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-05 12:00:00');
    $test = Test::factory()->for($user)->create(['words' => array_fill(0, 10, 'کتێب')]);
    Carbon::setTestNow('2026-11-05 12:00:15');
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => robotKeystrokes(str_repeat('کتێب ', 10))])
        ->assertOk()->assertJsonPath('data.status', 'rejected');

    Event::assertNotDispatched(LeaderboardUpdated::class);
});

it('goes through the queue', function () {
    Queue::fake([BroadcastEvent::class]);

    LeaderboardUpdated::dispatch(15, LeaderboardPeriod::All);

    Queue::assertPushed(BroadcastEvent::class);
});

it('broadcasts the whole top 50 on the public channel, as the contract says', function () {
    $user = User::factory()->create(['username' => 'ئالوەند', 'avatar_path' => 'avatars/abc.webp']);
    Carbon::setTestNow('2026-11-05 12:00:00');
    rankUser($user, 80.5, 60);
    $event = new LeaderboardUpdated(60, LeaderboardPeriod::Daily);

    expect($event->broadcastAs())->toBe('LeaderboardUpdated')
        ->and($event->broadcastOn()[0]->name)->toBe('leaderboard.60')
        ->and($event->broadcastWith())->toBe([
            'duration' => 60,
            'period' => 'daily',
            'top' => [[
                'rank' => 1,
                'username' => 'ئالوەند',
                'avatar_url' => 'http://localhost/storage/avatars/abc.webp',
                'wpm' => 80.5,
                'accuracy' => 96.5,
                'achieved_at' => '2026-11-05T12:00:00+00:00',
            ]],
        ]);
});

it('keeps phone numbers out of the broadcast', function () {
    $user = User::factory()->create();
    rankUser($user, 80.0);

    $payload = json_encode((new LeaderboardUpdated(15, LeaderboardPeriod::All))->broadcastWith());

    expect($payload)->not->toContain($user->phone)->not->toContain('phone');
});

it('caps the broadcast at 50 people', function () {
    User::factory()->count(51)->create()->each(fn (User $user) => rankUser($user, 100.0));

    expect((new LeaderboardUpdated(15, LeaderboardPeriod::All))->broadcastWith()['top'])->toHaveCount(50);
});
