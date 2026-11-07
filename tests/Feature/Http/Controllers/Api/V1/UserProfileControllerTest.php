<?php

use App\Models\Test;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

it('shows a public profile, exactly as the contract says', function () {
    Carbon::setTestNow('2026-11-05 12:00:00');
    $user = User::factory()->create(['username' => 'ئالوەند', 'avatar_path' => 'avatars/abc.webp']);
    Test::factory()->for($user)->completed(60.0)->create(['duration_s' => 15]);
    Test::factory()->for($user)->completed(92.0)->create(['duration_s' => 15, 'accuracy' => 97.5]);
    Test::factory()->for($user)->completed(70.0)->create(['duration_s' => 60]);

    $response = $this->getJson('/api/v1/users/'.rawurlencode('ئالوەند'));

    $response->assertOk()->assertExactJson(['data' => [
        'username' => 'ئالوەند',
        'avatar_url' => 'http://localhost/storage/avatars/abc.webp',
        'joined_at' => '2026-11-05T12:00:00+00:00',
        'tests_completed' => 3,
        'bests' => [
            ['duration' => 15, 'wpm' => 92, 'accuracy' => 97.5, 'achieved_at' => '2026-11-05T12:00:00+00:00'],
            ['duration' => 60, 'wpm' => 70, 'accuracy' => 96.5, 'achieved_at' => '2026-11-05T12:00:00+00:00'],
        ],
    ]]);
});

it('gives a null picture and no bests to someone who has done nothing', function () {
    $user = User::factory()->create();

    $response = $this->getJson("/api/v1/users/{$user->username}");

    $response->assertOk()
        ->assertJsonPath('data.avatar_url', null)
        ->assertJsonPath('data.tests_completed', 0)
        ->assertJsonPath('data.bests', []);
});

it('counts only completed tests', function () {
    $user = User::factory()->create();
    Test::factory()->for($user)->completed()->create();
    Test::factory()->for($user)->rejected()->create();
    Test::factory()->for($user)->create();

    $this->getJson("/api/v1/users/{$user->username}")->assertJsonPath('data.tests_completed', 1);
});

it('finds a name typed with the Arabic forms of its letters', function () {
    User::factory()->create(['username' => 'کوردی']);

    $response = $this->getJson('/api/v1/users/'.rawurlencode('كوردي'));

    $response->assertOk()->assertJsonPath('data.username', 'کوردی');
});

it('never shows a phone number, an id or settings', function () {
    $user = User::factory()->create();

    $response = $this->getJson("/api/v1/users/{$user->username}");

    expect(array_keys($response->json('data')))->toBe(['username', 'avatar_url', 'joined_at', 'tests_completed', 'bests'])
        ->and($response->getContent())->not->toContain($user->phone);
});

it('answers 404 for an unknown name', function (string $language, string $message) {
    $response = $this->withHeader('Accept-Language', $language)->getJson('/api/v1/users/'.rawurlencode('نەناسراو'));

    $response->assertNotFound()->assertExactJson(['message' => $message]);
})->with([
    'English' => ['en', 'Not found.'],
    'Kurdish by default' => ['', 'نەدۆزرایەوە.'],
]);

it('runs the same queries however many tests a user has', function () {
    $user = User::factory()->create();
    $countQueries = function () use ($user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/v1/users/{$user->username}")->assertOk();

        return count(DB::getQueryLog());
    };

    Test::factory()->for($user)->completed()->create();
    $forOneTest = $countQueries();
    Test::factory()->for($user)->completed()->count(10)->create();

    expect($countQueries())->toBe($forOneTest);
});
