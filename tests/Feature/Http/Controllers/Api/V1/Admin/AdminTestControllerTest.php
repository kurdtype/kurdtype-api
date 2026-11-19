<?php

use App\Events\LeaderboardUpdated;
use App\Models\Test;
use App\Models\User;
use App\Services\LeaderboardService;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

it('lists recent results that are very fast or reached the top 10', function () {
    $this->travelTo('2026-11-19 12:00:00');
    $fast = Test::factory()->completed(160.0)->create(['finished_at' => '2026-11-19 10:00:00']);
    $topTen = Test::factory()->completed(95.0)->create(['finished_at' => '2026-11-18 10:00:00', 'rank_at_finish' => 3]);
    Test::factory()->completed(95.0)->create(['finished_at' => '2026-11-18 10:00:00', 'rank_at_finish' => 11]);
    Test::factory()->completed(160.0)->create(['finished_at' => '2026-10-01 10:00:00']);
    Test::factory()->rejected(400.0)->create(['finished_at' => '2026-11-19 10:00:00']);
    Sanctum::actingAs(User::factory()->admin()->create());

    $response = $this->getJson('/api/v1/admin/tests/suspicious');

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0', [
            'id' => $fast->id,
            'user' => ['id' => $fast->user_id, 'username' => $fast->user->username],
            'duration' => 15,
            'wpm' => 160,
            'raw_wpm' => 160,
            'accuracy' => $fast->accuracy,
            'finished_at' => $fast->finished_at->toIso8601String(),
        ])
        ->assertJsonPath('data.1.id', $topTen->id)
        ->assertJsonPath('meta.total', 2);
});

it('remembers the rank a test reached when it finished', function () {
    $user = User::factory()->create();

    takeTest($user)->assertOk()->assertJsonPath('data.rank', 1);

    expect(Test::query()->sole()->rank_at_finish)->toBe(1);
});

it('deletes a result and drops its owner to their next best', function () {
    Event::fake([LeaderboardUpdated::class]);
    $this->travelTo('2026-11-05 13:00:00');
    $cheater = User::factory()->create();
    $cheated = rankUser($cheater, 250.0);
    rankUser($cheater, 60.0, finishedAt: '2026-11-05 11:00:00');
    Sanctum::actingAs(User::factory()->admin()->create());
    $leaderboard = app(LeaderboardService::class);

    $this->deleteJson("/api/v1/admin/tests/{$cheated->id}")->assertNoContent();

    expect(Test::query()->find($cheated->id))->toBeNull()
        ->and(boardWpm($leaderboard->key(15, null), $cheater->id))->toBe(60.0)
        ->and(boardWpm($leaderboard->key(15, '2026-11-05'), $cheater->id))->toBe(60.0);
    Event::assertDispatched(LeaderboardUpdated::class);
});

it('takes someone off a board when their only result is deleted', function () {
    $this->travelTo('2026-11-05 13:00:00');
    $cheater = User::factory()->create();
    $cheated = rankUser($cheater, 250.0);
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->deleteJson("/api/v1/admin/tests/{$cheated->id}")->assertNoContent();

    expect(boardWpms(app(LeaderboardService::class)->key(15, null)))->toBe([]);
});

it('answers 404 for a result that does not exist', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->deleteJson('/api/v1/admin/tests/01JC8Q2W3E4R5T6Y7U8I9O0P1A')->assertNotFound();
});

it('refuses anyone who is not an admin', function () {
    $test = Test::factory()->completed()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/admin/tests/suspicious')->assertForbidden();
    $this->deleteJson("/api/v1/admin/tests/{$test->id}")->assertForbidden();

    expect(Test::query()->find($test->id))->not->toBeNull();
});
