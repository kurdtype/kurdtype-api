<?php

use App\Events\LeaderboardUpdated;
use App\Models\Test;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\LeaderboardService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('lists accounts newest first with full contact details', function () {
    $this->freezeSecond();
    $admin = User::factory()->admin()->create(['username' => 'boss']);
    $player = User::factory()->withEmail('player@example.com')->create(['username' => 'player']);
    Test::factory()->for($player)->completed(91.5)->create();
    Test::factory()->for($player)->completed(80.0)->create();
    Test::factory()->for($player)->rejected()->create();
    Sanctum::actingAs($admin);

    $response = $this->getJson('/api/v1/admin/users');

    $response->assertOk()
        ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 1, 'per_page' => 25, 'total' => 2])
        ->assertJsonPath('data.0', [
            'id' => $player->id,
            'username' => 'player',
            'email' => 'player@example.com',
            'phone' => null,
            'is_verified' => true,
            'is_admin' => false,
            'has_password' => true,
            'tests_completed' => 2,
            'best_wpm' => 91.5,
            'created_at' => now()->toIso8601String(),
        ])
        ->assertJsonPath('data.1.username', 'boss')
        ->assertJsonPath('data.1.best_wpm', null)
        ->assertJsonMissingPath('links');
});

it('searches usernames, emails and phone numbers', function (string $search, string $expected) {
    Sanctum::actingAs(User::factory()->admin()->create(['username' => 'boss', 'phone' => '9647700000000']));
    User::factory()->create(['username' => 'ئالوەند', 'phone' => '9647501234567']);
    User::factory()->withEmail('someone@kurd.example')->create(['username' => 'someone']);

    $response = $this->getJson('/api/v1/admin/users?search='.urlencode($search));

    $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.username', $expected);
})->with([
    'username' => ['ئالوە', 'ئالوەند'],
    'email' => ['kurd.example', 'someone'],
    'phone' => ['501234', 'ئالوەند'],
]);

it('treats % and _ in a search as plain characters', function () {
    Sanctum::actingAs(User::factory()->admin()->create(['username' => 'boss']));
    User::factory()->create(['username' => 'a_b']);
    User::factory()->create(['username' => 'axb']);

    $this->getJson('/api/v1/admin/users?search=a_b')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/users?search=%25')->assertOk()->assertJsonCount(0, 'data');
});

it('deletes an account with its tests, codes, tokens and picture, and takes it off the boards', function () {
    Storage::fake('public');
    Event::fake([LeaderboardUpdated::class]);
    $this->travelTo('2026-11-05 13:00:00');
    $player = User::factory()->withEmail('player@example.com')->create(['avatar_path' => 'avatars/player.webp']);
    Storage::disk('public')->put('avatars/player.webp', 'image');
    $player->createToken('web');
    rankUser($player, 90.0);
    VerificationCode::factory()->email('player@example.com')->create();
    $other = User::factory()->create();
    rankUser($other, 70.0);
    Sanctum::actingAs(User::factory()->admin()->create());
    $leaderboard = app(LeaderboardService::class);

    $this->deleteJson("/api/v1/admin/users/{$player->id}")->assertNoContent();

    expect(User::query()->find($player->id))->toBeNull()
        ->and(Test::query()->where('user_id', $player->id)->count())->toBe(0)
        ->and(VerificationCode::query()->count())->toBe(0)
        ->and($player->tokens()->count())->toBe(0)
        ->and(boardWpms($leaderboard->key(15, null)))->toBe([$other->id => 70.0])
        ->and(boardWpms($leaderboard->key(15, '2026-11-05')))->toBe([$other->id => 70.0]);
    Storage::disk('public')->assertMissing('avatars/player.webp');
    Event::assertDispatched(LeaderboardUpdated::class);
});

it('refuses to delete an admin, including yourself', function () {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    Sanctum::actingAs($admin);

    $this->withHeader('Accept-Language', 'en')->deleteJson("/api/v1/admin/users/{$admin->id}")
        ->assertUnprocessable()
        ->assertExactJson(['message' => 'An admin account cannot be deleted.']);
    $this->deleteJson("/api/v1/admin/users/{$otherAdmin->id}")->assertUnprocessable();

    expect(User::query()->count())->toBe(2);
});

it('answers 404 for an account that does not exist', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->deleteJson('/api/v1/admin/users/999999')->assertNotFound();
});

it('refuses anyone who is not an admin', function () {
    $player = User::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/admin/users')->assertForbidden();
    $this->deleteJson("/api/v1/admin/users/{$player->id}")->assertForbidden();

    expect(User::query()->find($player->id))->not->toBeNull();
});
