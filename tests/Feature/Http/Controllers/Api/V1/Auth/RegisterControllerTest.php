<?php

use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use App\Jobs\SendVerificationCode;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    fakeTurnstile();
    Queue::fake([SendVerificationCode::class]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function registration(array $overrides = []): array
{
    return array_filter([
        'email' => 'alwand@example.com',
        'username' => 'alwand',
        'password' => 'kurdish123',
        'password_confirmation' => 'kurdish123',
        'turnstile_token' => 'token',
        ...$overrides,
    ], fn (mixed $value): bool => $value !== null);
}

it('creates an unconfirmed email account and emails it a code', function () {
    $response = $this->withHeader('Accept-Language', 'en')->postJson('/api/v1/auth/register', registration());

    $response->assertAccepted()->assertExactJson([
        'message' => 'We sent a code to your email.',
        'channel' => 'email',
        'expires_in' => 600,
        'resend_after' => 60,
    ]);

    $user = User::query()->sole();
    expect($user->email)->toBe('alwand@example.com')
        ->and($user->phone)->toBeNull()
        ->and($user->username)->toBe('alwand')
        ->and(Hash::check('kurdish123', $user->password))->toBeTrue()
        ->and($user->isVerified())->toBeFalse()
        ->and($user->is_admin)->toBeFalse()
        ->and($user->settings['language'])->toBe('en')
        ->and($user->tokens()->count())->toBe(0);

    $code = VerificationCode::query()->sole();
    expect($code->destination)->toBe('alwand@example.com')
        ->and($code->channel)->toBe(CodeChannel::Email)
        ->and($code->purpose)->toBe(CodePurpose::Verify);

    Queue::assertPushed(SendVerificationCode::class, fn (SendVerificationCode $job): bool => $job->destination === 'alwand@example.com'
        && $job->channel === CodeChannel::Email
        && $job->purpose === CodePurpose::Verify
        && $job->locale === 'en'
        && Hash::check($job->code, $code->code_hash));
});

it('creates a phone account and sends its code on WhatsApp', function () {
    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson('/api/v1/auth/register', registration(['email' => null, 'phone' => '9647501234567']));

    $response->assertAccepted()
        ->assertJsonPath('channel', 'whatsapp')
        ->assertJsonPath('message', 'We sent a code on WhatsApp.');
    expect(User::query()->sole()->phone)->toBe('9647501234567');
    Queue::assertPushed(SendVerificationCode::class, fn (SendVerificationCode $job): bool => $job->channel === CodeChannel::Whatsapp);
});

it('stores the email in lower case without spaces', function () {
    $this->postJson('/api/v1/auth/register', registration(['email' => '  Alwand@Example.COM ']))->assertAccepted();

    expect(User::query()->sole()->email)->toBe('alwand@example.com');
});

it('sends the turnstile token and the visitor IP to Cloudflare', function () {
    $this->postJson('/api/v1/auth/register', registration(['turnstile_token' => 'abc']))->assertAccepted();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request['secret'] === 'test-turnstile-secret'
        && $request['response'] === 'abc'
        && $request['remoteip'] === '127.0.0.1');
});

it('refuses a failed bot check before creating anything', function () {
    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson('/api/v1/auth/register', registration(['turnstile_token' => 'fail']));

    $response->assertUnprocessable()
        ->assertJsonPath('errors.turnstile_token', ['The bot check failed. Please try again.']);
    expect(User::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('refuses the sign-up when Cloudflare cannot be reached', function () {
    Http::fake(['https://challenges.cloudflare.com/*' => Http::failedConnection()]);

    $response = $this->postJson('/api/v1/auth/register', registration());

    $response->assertUnprocessable()->assertJsonValidationErrors(['turnstile_token']);
    expect(User::query()->count())->toBe(0);
});

it('tries Cloudflare once more when the first connection fails', function () {
    Http::fake(['https://challenges.cloudflare.com/*' => Http::sequence()
        ->pushFailedConnection()
        ->push(['success' => true])]);

    $this->postJson('/api/v1/auth/register', registration())->assertAccepted();

    Http::assertSentCount(2);
    expect(User::query()->count())->toBe(1);
});

it('does not ask Cloudflare when another field is already wrong', function () {
    $this->postJson('/api/v1/auth/register', registration(['password_confirmation' => 'different1']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password'])
        ->assertJsonMissingValidationErrors(['turnstile_token']);

    Http::assertNothingSent();
});

it('refuses an email or phone that a confirmed account has', function (Closure $existing, array $payload, string $field) {
    $existing();

    $response = $this->withHeader('Accept-Language', 'en')->postJson('/api/v1/auth/register', registration($payload));

    $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
    expect(User::query()->count())->toBe(1);
    Queue::assertNothingPushed();
})->with([
    'email' => [fn () => User::factory()->withEmail('alwand@example.com')->create(), [], 'email'],
    'email in another case' => [fn () => User::factory()->withEmail('alwand@example.com')->create(), ['email' => 'ALWAND@example.com'], 'email'],
    'phone' => [fn () => User::factory()->create(['phone' => '9647501234567']), ['email' => null, 'phone' => '9647501234567'], 'phone'],
    'phone of an account from before passwords' => [fn () => User::factory()->withoutPassword()->create(['phone' => '9647501234567']), ['email' => null, 'phone' => '9647501234567'], 'phone'],
]);

it('tells the person to log in when the email already has an account', function () {
    User::factory()->withEmail('alwand@example.com')->create();

    $response = $this->withHeader('Accept-Language', 'en')->postJson('/api/v1/auth/register', registration());

    $response->assertJsonPath('errors.email', ['This email already has an account. Log in, or reset your password.']);
});

it('takes over an unconfirmed account with the same address', function () {
    $pending = User::factory()->withEmail('alwand@example.com')->unverified()->create(['username' => 'squatter']);
    VerificationCode::factory()->email('alwand@example.com')->create();

    $response = $this->postJson('/api/v1/auth/register', registration(['username' => 'alwand']));

    $response->assertAccepted();
    $user = User::query()->sole();
    expect($user->id)->toBe($pending->id)
        ->and($user->username)->toBe('alwand')
        ->and(Hash::check('kurdish123', $user->password))->toBeTrue()
        ->and(VerificationCode::query()->whereNull('consumed_at')->count())->toBe(1);
});

it('lets someone taking over an unconfirmed account keep its username', function () {
    User::factory()->withEmail('alwand@example.com')->unverified()->create(['username' => 'alwand']);

    $this->postJson('/api/v1/auth/register', registration())->assertAccepted();

    expect(User::query()->count())->toBe(1);
});

it('refuses a username someone else has', function () {
    User::factory()->create(['username' => 'Alwand']);

    $response = $this->postJson('/api/v1/auth/register', registration(['username' => 'alwand']));

    $response->assertUnprocessable()->assertJsonValidationErrors(['username']);
});

it('stores lookalike letters and digits in their plain form', function () {
    $this->postJson('/api/v1/auth/register', registration(['username' => 'كاكي٧']))->assertAccepted();

    expect(User::query()->sole()->username)->toBe('کاکی7');
});

it('refuses a badly formed sign-up', function (array $overrides, string $field) {
    $response = $this->postJson('/api/v1/auth/register', registration($overrides));

    $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
    expect(User::query()->count())->toBe(0);
})->with([
    'no email or phone' => [['email' => null], 'email'],
    'both email and phone' => [['phone' => '9647501234567'], 'email'],
    'bad email' => [['email' => 'not-an-email'], 'email'],
    'array email' => [['email' => ['a@example.com']], 'email'],
    'non-Iraqi phone' => [['email' => null, 'phone' => '9715012345678'], 'phone'],
    'missing username' => [['username' => null], 'username'],
    'short username' => [['username' => 'ab'], 'username'],
    'mixed alphabets' => [['username' => 'alwandئالوەند'], 'username'],
    'reserved username' => [['username' => 'Admin'], 'username'],
    'digits-only username' => [['username' => '07501234567'], 'username'],
    'username containing the site name' => [['username' => 'kurdtype_team'], 'username'],
    'missing password' => [['password' => null], 'password'],
    'short password' => [['password' => 'abc12', 'password_confirmation' => 'abc12'], 'password'],
    'password without a number' => [['password' => 'kurdishkurdish', 'password_confirmation' => 'kurdishkurdish'], 'password'],
    'password without a letter' => [['password' => '1234567890', 'password_confirmation' => '1234567890'], 'password'],
    'confirmation does not match' => [['password_confirmation' => 'kurdish124'], 'password'],
    'missing turnstile token' => [['turnstile_token' => null], 'turnstile_token'],
]);

it('limits one address to 3 codes a minute from one IP', function () {
    foreach (range(1, 3) as $request) {
        $this->postJson('/api/v1/auth/register', registration())->assertAccepted();
    }

    $this->postJson('/api/v1/auth/register', registration())
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});

it('limits one address to 10 codes a day, from any IP', function () {
    foreach (range(1, 10) as $request) {
        $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$request}"])
            ->postJson('/api/v1/auth/register', registration())
            ->assertAccepted();
        $this->travel(61)->minutes();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
        ->postJson('/api/v1/auth/register', registration())
        ->assertTooManyRequests();
});
