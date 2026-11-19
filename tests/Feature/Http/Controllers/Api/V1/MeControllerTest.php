<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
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
        'email_masked' => null,
        'phone_masked' => '96475*****567',
        'has_password' => true,
        'is_admin' => false,
        'username_change_available_at' => null,
        'avatar_url' => null,
        'created_at' => now()->toIso8601String(),
        'settings' => [
            'language' => 'ckb',
            'duration' => 30,
            'theme' => 'dark',
            'font_size' => 28,
            'sound' => true,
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

it('does not accept a session login', function () {
    $this->actingAs(User::factory()->create(), 'web');

    $response = $this->getJson('/api/v1/me');

    $response->assertUnauthorized();
});

it('refuses an invalid token', function () {
    $response = $this->withToken('1|not-a-real-token')->getJson('/api/v1/me');

    $response->assertUnauthorized();
});

it('accepts a token for 30 days and refuses it after that', function () {
    $this->freezeTime();
    $token = User::factory()->create()->createToken('web')->plainTextToken;

    $this->travel(43199)->minutes();
    $this->withToken($token)->getJson('/api/v1/me')->assertOk();

    Auth::forgetGuards();
    $this->travel(2)->minutes();
    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
});

it('sets a username for a new user', function (string $username) {
    $user = User::factory()->withoutUsername()->create();
    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/me', ['username' => $username]);

    $response->assertOk()->assertJsonPath('data.username', $username);
    expect($user->refresh()->username)->toBe($username);
})->with([
    'Kurdish letters' => ['ئالوەند'],
    'first half of the Sorani alphabet' => ['ئابپتجچحخدرڕزژسشعغفڤ'],
    'second half of the Sorani alphabet' => ['قکگلڵمنهەوۆیێ'],
    'Kurdish letters with digits' => ['ئالوەند99'],
    'Latin letters, digits and underscore' => ['alwand_99'],
    'shortest allowed' => ['abc'],
    'longest allowed' => ['abcdefghijklmnopqrst'],
]);

it('stores Arabic letters in their Kurdish form', function (string $username) {
    $user = User::factory()->withoutUsername()->create();
    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/me', ['username' => $username]);

    $response->assertOk()->assertJsonPath('data.username', 'کاکی');
    expect($user->refresh()->username)->toBe('کاکی');
})->with([
    'yeh and kaf' => ['كاكي'],
    'alef maksura' => ['كاكى'],
]);

it('stores lookalike letters and Kurdish digits in their plain form', function (string $username, string $stored) {
    $user = User::factory()->withoutUsername()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', ['username' => $username])->assertOk();

    expect($user->refresh()->username)->toBe($stored);
})->with([
    'heh doachashmee' => ['ھەڵۆ', 'هەڵۆ'],
    'high hamza' => ['ٸاسۆ', 'ئاسۆ'],
    'Kurdish digits' => ['ئالوەند٩٩', 'ئالوەند99'],
    'Persian digits' => ['ئالوەند۹۹', 'ئالوەند99'],
]);

it('lets a username change once every 30 days', function () {
    $this->freezeSecond();
    $user = User::factory()->create(['username' => 'alwand']);
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', ['username' => 'first_change'])
        ->assertOk()
        ->assertJsonPath('data.username_change_available_at', now()->addDays(30)->toIso8601String());
    expect($user->refresh()->username_changed_at->equalTo(now()))->toBeTrue();

    $this->travel(29)->days();
    $this->withHeader('Accept-Language', 'en')->patchJson('/api/v1/me', ['username' => 'second_change'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.username', ['You can change your username once every 30 days.']);

    $this->travel(1)->days();
    $this->patchJson('/api/v1/me', ['username' => 'second_change'])->assertOk();
});

it('does not start the wait when a first username is chosen', function () {
    $user = User::factory()->withoutUsername()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', ['username' => 'first'])->assertOk();
    $this->patchJson('/api/v1/me', ['username' => 'second'])->assertOk();

    expect($user->refresh()->username)->toBe('second');
});

it('accepts an old username that breaks the new rules when it is sent unchanged', function () {
    $user = User::factory()->create(['username' => 'alwandئالوەند', 'username_changed_at' => now()]);
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', ['username' => 'alwandئالوەند'])
        ->assertOk()
        ->assertJsonPath('data.username', 'alwandئالوەند');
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

it('cannot be used to copy a name with an invisible character on the end', function () {
    User::factory()->create(['username' => 'ئالوەند']);
    Sanctum::actingAs(User::factory()->create());

    $response = $this->patchJson('/api/v1/me', ['username' => "ئالوەند\u{061C}"]);

    $response->assertUnprocessable()->assertJsonValidationErrors(['username']);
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

it('answers 422 when someone else takes the username at the same moment', function () {
    User::updating(fn () => User::withoutEvents(fn () => User::factory()->create(['username' => 'alwand'])));
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', 'en')->patchJson('/api/v1/me', ['username' => 'alwand']);

    $response->assertUnprocessable()
        ->assertJsonPath('errors.username', ['The username has already been taken.']);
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
    'invisible letter mark' => ["ئالو\u{061C}ەند"],
    'kashida' => ['ئالـوەند'],
    'Arabic comma' => ["ئالوەند\u{060C}"],
    'Arabic number sign' => ["ئالوەند\u{0600}"],
    'combining mark' => ["ئالوەند\u{064E}"],
    'Arabic full stop' => ["ئالوەند\u{06D4}"],
    'Latin and Kurdish mixed' => ['alwandئالوەند'],
    'Arabic letter not in Sorani' => ['ثالوەند'],
    'reserved' => ['admin'],
    'digits only' => ['07501234567'],
    'digits and underscore only' => ['123_456'],
    'reserved in another case' => ['KurdType'],
    'reserved in Kurdish' => ['کوردتایپ'],
    'integer' => [12345],
    'array' => [['alwand']],
]);

it('refuses to change a username without a token', function () {
    $response = $this->patchJson('/api/v1/me', ['username' => 'alwand']);

    $response->assertUnauthorized();
});
