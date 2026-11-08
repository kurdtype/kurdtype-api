<?php

use App\Models\Test;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

it('lists a completed test in the contract shape', function () {
    Carbon::setTestNow('2026-11-05 12:00:00');
    $user = User::factory()->create();
    $test = Test::factory()->for($user)->completed(87.4)->create(['duration_s' => 30]);
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/tests');

    $response->assertOk()->assertExactJson([
        'data' => [[
            'id' => $test->id,
            'duration' => 30,
            'status' => 'completed',
            'wpm' => 87.4,
            'raw_wpm' => 87.4,
            'accuracy' => 96.5,
            'correct_chars' => 100,
            'incorrect_chars' => 4,
            'is_personal_best' => true,
            'rank' => null,
            'reject_reason' => null,
            'finished_at' => '2026-11-05T12:00:00+00:00',
        ]],
        'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 1],
    ]);
});

it('lists the newest test first', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-05 12:00:00');
    $oldest = Test::factory()->for($user)->completed()->create();
    Carbon::setTestNow('2026-11-05 14:00:00');
    $newest = Test::factory()->for($user)->completed()->create();
    Carbon::setTestNow('2026-11-05 13:00:00');
    $middle = Test::factory()->for($user)->completed()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/tests');

    expect($response->json('data.*.id'))->toBe([$newest->id, $middle->id, $oldest->id]);
});

it('splits history into pages of 20', function () {
    $user = User::factory()->create();
    Test::factory()->for($user)->completed()->count(21)->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/tests?page=2');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta', ['current_page' => 2, 'last_page' => 2, 'per_page' => 20, 'total' => 21]);
});

it('filters by duration', function () {
    $user = User::factory()->create();
    $thirtySeconds = Test::factory()->for($user)->completed()->create(['duration_s' => 30]);
    Test::factory()->for($user)->completed()->create(['duration_s' => 60]);
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/tests?duration=30');

    expect($response->json('data.*.id'))->toBe([$thirtySeconds->id]);
});

it('leaves out rejected tests, unfinished tests and other users\' tests', function () {
    $user = User::factory()->create();
    Test::factory()->for($user)->rejected()->create();
    Test::factory()->for($user)->create();
    Test::factory()->completed()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/tests');

    $response->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
});

it('marks only the best test of each duration as the personal best', function () {
    $user = User::factory()->create();
    $slower = Test::factory()->for($user)->completed(70)->create(['duration_s' => 15]);
    $fastest = Test::factory()->for($user)->completed(90)->create(['duration_s' => 15]);
    $otherDuration = Test::factory()->for($user)->completed(50)->create(['duration_s' => 30]);
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/tests');

    expect(collect($response->json('data'))->pluck('is_personal_best', 'id')->all())->toEqual([
        $slower->id => false,
        $fastest->id => true,
        $otherDuration->id => true,
    ]);
});

it('gives the personal best to the earlier test when two tie', function () {
    $user = User::factory()->create();
    Carbon::setTestNow('2026-11-05 12:00:00');
    $earlier = Test::factory()->for($user)->completed(80)->create();
    Carbon::setTestNow('2026-11-05 13:00:00');
    $later = Test::factory()->for($user)->completed(80)->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me/tests');

    expect(collect($response->json('data'))->pluck('is_personal_best', 'id')->all())->toEqual([
        $later->id => false,
        $earlier->id => true,
    ]);
});

it('answers 401 for a guest', function () {
    $response = $this->getJson('/api/v1/me/tests');

    $response->assertUnauthorized();
});

it('answers 422 for a duration outside the contract', function (mixed $duration) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->getJson('/api/v1/me/tests?'.http_build_query(['duration' => $duration]));

    $response->assertUnprocessable()->assertJsonValidationErrors(['duration']);
})->with(['not an allowed length' => [7], 'text' => ['long']]);

it('answers 422 for a page outside the contract', function (string $language, string $page, string $message) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', $language)->getJson("/api/v1/me/tests?page={$page}");

    $response->assertUnprocessable()->assertJsonPath('errors.page', [$message]);
})->with([
    'zero' => ['en', '0', 'The page field must be at least 1.'],
    'negative' => ['en', '-1', 'The page field must be at least 1.'],
    'text' => ['en', 'abc', 'The page field must be an integer.'],
    'too large' => ['en', '9223372036854775807', 'The page field must not be greater than 1000000.'],
    'Kurdish' => ['', '0', 'خانەی پەڕە نابێت لە 1 کەمتر بێت.'],
    'Kurdish, too large' => ['', '1000001', 'خانەی پەڕە نابێت لە 1000000 زیاتر بێت.'],
]);

it('explains a bad duration in both languages', function (string $language, string $message) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', $language)->getJson('/api/v1/me/tests?duration=7');

    $response->assertUnprocessable()->assertJsonPath('errors.duration', [$message]);
})->with([
    'Kurdish' => ['', 'بەهای ماوە هەڵەیە.'],
    'English' => ['en', 'The selected duration is invalid.'],
]);
