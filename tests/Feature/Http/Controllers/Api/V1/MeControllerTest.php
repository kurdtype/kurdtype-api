<?php

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('returns the logged-in user in the contract shape with default settings', function () {
    $this->freezeSecond();
    $user = User::factory()->create(['phone' => '9647501234567', 'username' => 'alwand']);
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me');

    $response->assertOk()->assertExactJson(['data' => [
        'id' => $user->id,
        'username' => 'alwand',
        'phone_masked' => '96475*****567',
        'avatar_url' => null,
        'created_at' => now()->toIso8601String(),
        'settings' => [
            'language' => 'ckb',
            'duration' => 30,
            'theme' => 'dark',
            'font_size' => 28,
            'sound' => false,
            'caret' => 'line',
        ],
    ]]);
});

it('returns the avatar url when the user has a picture', function () {
    Sanctum::actingAs(User::factory()->create(['avatar_path' => 'avatars/picture.webp']));

    $response = $this->getJson('/api/v1/me');

    $response->assertOk()
        ->assertJsonPath('data.avatar_url', Storage::disk('public')->url('avatars/picture.webp'));
});

it('refuses to show a user without a token', function () {
    $response = $this->getJson('/api/v1/me');

    $response->assertUnauthorized();
});

it('answers 401 in JSON when the client does not ask for JSON', function () {
    $response = $this->get('/api/v1/me');

    $response->assertUnauthorized()->assertJsonStructure(['message']);
});

it('refuses an invalid token', function () {
    $response = $this->withToken('1|not-a-real-token')->getJson('/api/v1/me');

    $response->assertUnauthorized();
});

it('sets a username for a new user', function (string $username) {
    $user = User::factory()->withoutUsername()->create();
    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/me', ['username' => $username]);

    $response->assertOk()->assertJsonPath('data.username', $username);
    expect($user->refresh()->username)->toBe($username);
})->with([
    'Kurdish letters' => ['ئالوەند'],
    'Latin letters, digits and underscore' => ['alwand_99'],
    'shortest allowed' => ['abc'],
    'longest allowed' => ['abcdefghijklmnopqrst'],
]);

it('stores Arabic letters in their Kurdish form', function () {
    $user = User::factory()->withoutUsername()->create();
    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/me', ['username' => 'كاكي']);

    $response->assertOk()->assertJsonPath('data.username', 'کاکی');
    expect($user->refresh()->username)->toBe('کاکی');
});

it('changes only the username', function () {
    $user = User::factory()->create(['phone' => '9647501234567']);
    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/me', ['username' => 'new_name', 'phone' => '9647509999999']);

    $response->assertOk();
    expect($user->refresh()->phone)->toBe('9647501234567');
});

it('lets a user keep their own username', function () {
    $user = User::factory()->create(['username' => 'alwand']);
    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/me', ['username' => 'alwand']);

    $response->assertOk();
});

it('refuses a username someone else has', function () {
    User::factory()->create(['username' => 'alwand']);
    Sanctum::actingAs(User::factory()->create());

    $response = $this->patchJson('/api/v1/me', ['username' => 'alwand']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['username']);
});

it('refuses a username that only differs by Arabic letters', function () {
    User::factory()->create(['username' => 'کاکی']);
    Sanctum::actingAs(User::factory()->create());

    $response = $this->patchJson('/api/v1/me', ['username' => 'كاكي']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['username']);
});

it('refuses a username that breaks the rules', function (mixed $username) {
    $user = User::factory()->create(['username' => 'alwand']);
    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/me', ['username' => $username]);

    $response->assertUnprocessable()->assertJsonValidationErrors(['username']);
    expect($user->refresh()->username)->toBe('alwand');
})->with([
    'missing' => [null],
    'too short' => ['ab'],
    'too long' => ['abcdefghijklmnopqrstu'],
    'space' => ['al wand'],
    'hyphen' => ['al-wand'],
    'emoji' => ['alwand😀'],
    'integer' => [12345],
    'array' => [['alwand']],
]);

it('refuses to change a username without a token', function () {
    $response = $this->patchJson('/api/v1/me', ['username' => 'alwand']);

    $response->assertUnauthorized();
});
