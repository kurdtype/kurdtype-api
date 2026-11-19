<?php

use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Support\Facades\Hash;

it('confirms an email account with its code and logs it in', function () {
    $user = User::factory()->withEmail('alwand@example.com')->unverified()->create();
    VerificationCode::factory()->email('alwand@example.com')->create();

    $response = $this->postJson('/api/v1/auth/verify', ['email' => 'Alwand@Example.com', 'code' => '123456']);

    $response->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.email_masked', 'al****@example.com')
        ->assertJsonPath('user.phone_masked', null)
        ->assertJsonPath('user.has_password', true)
        ->assertJsonPath('user.is_admin', false)
        ->assertJsonMissingPath('user.email')
        ->assertJsonMissingPath('user.password')
        ->assertJsonMissingPath('is_new');
    expect($user->refresh()->email_verified_at)->not->toBeNull()
        ->and($user->tokens()->count())->toBe(1);

    $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk();
});

it('confirms a phone account with its WhatsApp code', function () {
    $user = User::factory()->unverified()->create(['phone' => '9647501234567']);
    VerificationCode::factory()->create(['destination' => '9647501234567']);

    $this->postJson('/api/v1/auth/verify', ['phone' => '9647501234567', 'code' => '123456'])
        ->assertOk()
        ->assertJsonPath('user.phone_masked', '96475*****567');

    expect($user->refresh()->phone_verified_at)->not->toBeNull();
});

it('refuses a wrong code and counts the try', function () {
    User::factory()->withEmail('alwand@example.com')->unverified()->create();
    $code = VerificationCode::factory()->email('alwand@example.com')->create();

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '000000']);

    $response->assertUnprocessable()->assertExactJson([
        'message' => 'The code is wrong or expired.',
        'errors' => ['code' => ['The code is wrong or expired.']],
    ]);
    expect($code->refresh()->attempts)->toBe(1);
});

it('refuses a code that cannot be used', function (Closure $createCode) {
    User::factory()->withEmail('alwand@example.com')->unverified()->create();
    $createCode();

    $this->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '123456'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);
})->with([
    'expired' => [fn () => VerificationCode::factory()->email('alwand@example.com')->expired()->create()],
    'already used' => [fn () => VerificationCode::factory()->email('alwand@example.com')->consumed()->create()],
    'out of tries' => [fn () => VerificationCode::factory()->email('alwand@example.com')->create(['attempts' => 5])],
    'meant for a password reset' => [fn () => VerificationCode::factory()->email('alwand@example.com')->reset()->create()],
    'sent to another address' => [fn () => VerificationCode::factory()->email('someone@example.com')->create()],
]);

it('refuses the right code when the account is gone', function () {
    VerificationCode::factory()->email('alwand@example.com')->create();

    $this->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '123456'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);
});

it('refuses the same code a second time', function () {
    User::factory()->withEmail('alwand@example.com')->unverified()->create();
    VerificationCode::factory()->email('alwand@example.com')->create();
    $this->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '123456'])->assertOk();

    $this->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '123456'])
        ->assertUnprocessable();
});

it('refuses an older code once a newer one was sent', function () {
    User::factory()->withEmail('alwand@example.com')->unverified()->create();
    VerificationCode::factory()->email('alwand@example.com')->consumed()->create(['code_hash' => Hash::make('111111')]);
    VerificationCode::factory()->email('alwand@example.com')->create();

    $this->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '111111'])
        ->assertUnprocessable();
});

it('locks an address for a day after 20 wrong codes', function () {
    User::factory()->withEmail('alwand@example.com')->unverified()->create();

    foreach (range(1, 4) as $code) {
        VerificationCode::factory()->email('alwand@example.com')->create();

        foreach (range(1, 5) as $wrongTry) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$code}"])
                ->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '000000'])
                ->assertUnprocessable();
        }
    }

    VerificationCode::factory()->email('alwand@example.com')->create();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])
        ->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '123456'])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');

    $this->travel(25)->hours();
    VerificationCode::factory()->email('alwand@example.com')->create();

    $this->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '123456'])->assertOk();
});

it('limits tries for an address from one IP to 10 a minute', function () {
    foreach (range(1, 10) as $request) {
        $this->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '000000'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/verify', ['email' => 'alwand@example.com', 'code' => '000000'])
        ->assertTooManyRequests();
});

it('refuses a badly formed request', function (array $payload, string $field) {
    $this->postJson('/api/v1/auth/verify', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'no address' => [['code' => '123456'], 'email'],
    'both addresses' => [['email' => 'a@example.com', 'phone' => '9647501234567', 'code' => '123456'], 'email'],
    'missing code' => [['email' => 'a@example.com'], 'code'],
    'short code' => [['email' => 'a@example.com', 'code' => '12345'], 'code'],
    'integer code' => [['email' => 'a@example.com', 'code' => 123456], 'code'],
]);
