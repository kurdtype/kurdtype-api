<?php

use App\Enums\CodeChannel;
use App\Jobs\SendVerificationCode;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    fakeTurnstile();
    Queue::fake([SendVerificationCode::class]);
});

/**
 * @return array<string, string>
 */
function login(string $login, string $password = 'password1'): array
{
    return ['login' => $login, 'password' => $password, 'turnstile_token' => 'token'];
}

it('logs in with an email, a phone or a username', function (string $login) {
    $user = User::factory()->withEmail('alwand@example.com')->create(['username' => 'ئالوەند']);
    User::factory()->create(['phone' => '9647501234567', 'username' => 'phoneuser']);

    $response = $this->postJson('/api/v1/auth/login', login($login));

    $response->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'username', 'email_masked', 'phone_masked', 'has_password', 'is_admin']]);
    $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', User::query()->where('username', $response->json('user.username'))->value('id'));

    if ($login !== '9647501234567') {
        expect($response->json('user.id'))->toBe($user->id);
    }
})->with([
    'email' => ['alwand@example.com'],
    'email in another case with spaces' => ['  ALWAND@example.com '],
    'phone' => ['9647501234567'],
    'username' => ['ئالوەند'],
    'username typed with an Arabic ي' => ['ئالوەند'],
]);

it('logs in with a username in another letter case', function () {
    $user = User::factory()->create(['username' => 'Alwand']);

    $this->postJson('/api/v1/auth/login', login('alwand'))
        ->assertOk()
        ->assertJsonPath('user.id', $user->id);
});

it('logs in an old all-digit username that looks like a phone number', function () {
    $user = User::factory()->create(['username' => '9647501234567', 'phone' => '9647700000000']);

    $this->postJson('/api/v1/auth/login', login('9647501234567'))
        ->assertOk()
        ->assertJsonPath('user.id', $user->id);
});

it('gives the same answer for a wrong password and an unknown login', function (Closure $setUp, string $login, string $password) {
    $setUp();

    $response = $this->withHeader('Accept-Language', 'en')->postJson('/api/v1/auth/login', login($login, $password));

    $response->assertUnprocessable()->assertExactJson([
        'message' => 'The login or password is wrong.',
        'errors' => ['login' => ['The login or password is wrong.']],
    ]);
})->with([
    'wrong password' => [fn () => User::factory()->create(['username' => 'alwand']), 'alwand', 'wrong-password1'],
    'unknown username' => [fn () => null, 'nobody', 'password1'],
    'unknown email' => [fn () => null, 'nobody@example.com', 'password1'],
    'account from before passwords' => [fn () => User::factory()->withoutPassword()->create(['username' => 'alwand']), 'alwand', 'password1'],
]);

it('sends a new code instead of logging in an unconfirmed account', function () {
    User::factory()->withEmail('alwand@example.com')->unverified()->create(['username' => 'alwand']);

    $response = $this->withHeader('Accept-Language', 'en')->postJson('/api/v1/auth/login', login('alwand'));

    $response->assertForbidden()->assertExactJson([
        'message' => 'Your account is not confirmed yet. We sent you a new code.',
        'needs_verification' => true,
        'channel' => 'email',
        'expires_in' => 600,
        'resend_after' => 60,
        'email' => 'alwand@example.com',
        'phone' => null,
    ]);
    Queue::assertPushed(SendVerificationCode::class, fn (SendVerificationCode $job): bool => $job->destination === 'alwand@example.com'
        && $job->channel === CodeChannel::Email);
});

it('does not tell a wrong password that the account is unconfirmed', function () {
    User::factory()->withEmail('alwand@example.com')->unverified()->create(['username' => 'alwand']);

    $this->postJson('/api/v1/auth/login', login('alwand', 'wrong-password1'))->assertUnprocessable();

    Queue::assertNothingPushed();
});

it('refuses a failed bot check before looking at the password', function () {
    User::factory()->create(['username' => 'alwand']);

    $this->postJson('/api/v1/auth/login', [...login('alwand'), 'turnstile_token' => 'fail'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['turnstile_token'])
        ->assertJsonMissingValidationErrors(['login']);
});

it('limits one login from one IP to 5 tries a minute', function () {
    User::factory()->create(['username' => 'alwand']);

    foreach (range(1, 5) as $try) {
        $this->postJson('/api/v1/auth/login', login('alwand', 'wrong-password1'))->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', login('alwand'))->assertTooManyRequests()->assertHeader('Retry-After');
});

it('limits one IP to 100 tries a minute over many logins', function () {
    foreach (range(1, 100) as $try) {
        $this->postJson('/api/v1/auth/login', ['login' => "user{$try}"])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', login('someone'))->assertTooManyRequests();
});

it('refuses a badly formed request without calling Cloudflare', function (array $payload, string $field) {
    $this->postJson('/api/v1/auth/login', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    Http::assertNothingSent();
})->with([
    'missing login' => [['password' => 'password1', 'turnstile_token' => 'token'], 'login'],
    'missing password' => [['login' => 'alwand', 'turnstile_token' => 'token'], 'password'],
    'missing token' => [['login' => 'alwand', 'password' => 'password1'], 'turnstile_token'],
    'array login' => [['login' => ['alwand'], 'password' => 'password1', 'turnstile_token' => 'token'], 'login'],
]);
