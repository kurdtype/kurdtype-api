<?php

use App\Models\Test;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

it('returns totals and the best test for each duration', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-05 12:00:00');
    Test::factory()->for($user)->completed(70)->create(['duration_s' => 15]);
    Carbon::setTestNow('2026-11-05 13:00:00');
    Test::factory()->for($user)->completed(90)->create(['duration_s' => 15]);
    Carbon::setTestNow('2026-11-05 14:00:00');
    Test::factory()->for($user)->completed(80)->create(['duration_s' => 60]);
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/stats');

    $response->assertOk()->assertExactJson(['data' => [
        'tests_completed' => 3,
        'seconds_typed' => 90,
        'bests' => [
            ['duration' => 15, 'wpm' => 90.0, 'accuracy' => 96.5, 'achieved_at' => '2026-11-05T13:00:00+00:00'],
            ['duration' => 60, 'wpm' => 80.0, 'accuracy' => 96.5, 'achieved_at' => '2026-11-05T14:00:00+00:00'],
        ],
    ]]);
});

it('ignores rejected and unfinished tests', function () {
    $user = User::factory()->create();
    Test::factory()->for($user)->completed(60)->create(['duration_s' => 15]);
    Test::factory()->for($user)->rejected(400)->create(['duration_s' => 15]);
    Test::factory()->for($user)->rejected(400)->create(['duration_s' => 120]);
    Test::factory()->for($user)->create(['duration_s' => 30]);
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/stats');

    $response->assertOk()
        ->assertJsonPath('data.tests_completed', 1)
        ->assertJsonPath('data.seconds_typed', 15)
        ->assertJsonCount(1, 'data.bests')
        ->assertJsonPath('data.bests.0.wpm', 60);
});

it('ignores other users\' tests', function () {
    Test::factory()->completed()->create();
    Sanctum::actingAs(User::factory()->create());

    $response = $this->getJson('/api/v1/me/stats');

    $response->assertOk()->assertExactJson(['data' => [
        'tests_completed' => 0,
        'seconds_typed' => 0,
        'bests' => [],
    ]]);
});

it('keeps the earlier date when two tests tie for best', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-05 12:00:00');
    Test::factory()->for($user)->completed(80)->create();
    Carbon::setTestNow('2026-11-05 13:00:00');
    Test::factory()->for($user)->completed(80)->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/stats');

    $response->assertJsonPath('data.bests.0.achieved_at', '2026-11-05T12:00:00+00:00');
});

it('answers 401 for a guest', function () {
    $response = $this->getJson('/api/v1/me/stats');

    $response->assertUnauthorized();
});
