<?php

use App\Jobs\SendOtpCode;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

it('logs in a new number with the code it was sent and creates the account', function () {
    Queue::fake([SendOtpCode::class]);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567'])->assertAccepted();

    $code = Queue::pushed(SendOtpCode::class)->sole()->code;

    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => $code]);

    $response->assertOk()
        ->assertJsonPath('is_new', true)
        ->assertJsonPath('user.username', null)
        ->assertJsonPath('user.phone_masked', '96475*****567')
        ->assertJsonMissingPath('user.phone')
        ->assertJsonStructure(['token', 'user' => ['id', 'username', 'avatar_url', 'created_at', 'settings']]);

    $user = User::query()->sole();
    expect($user->phone)->toBe('9647501234567')
        ->and($user->phone_verified_at)->not->toBeNull()
        ->and($user->tokens()->count())->toBe(1);

    $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk();
});

it('logs in an existing user without creating a second account', function () {
    $user = User::factory()->create();
    OtpCode::factory()->create(['phone' => $user->phone]);

    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => $user->phone, 'code' => '123456']);

    $response->assertOk()
        ->assertJsonPath('is_new', false)
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.username', $user->username);
    expect(User::query()->count())->toBe(1);
});

it('refuses a wrong code and counts the try', function () {
    $otpCode = OtpCode::factory()->create();

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson('/api/v1/auth/otp/verify', ['phone' => $otpCode->phone, 'code' => '000000']);

    $response->assertUnprocessable()->assertExactJson([
        'message' => 'The code is wrong or expired.',
        'errors' => ['code' => ['The code is wrong or expired.']],
    ]);
    expect($otpCode->refresh()->attempts)->toBe(1)
        ->and(User::query()->count())->toBe(0);
});

it('refuses a code that cannot be used', function (Closure $createOtpCode) {
    $otpCode = $createOtpCode();

    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => $otpCode->phone, 'code' => '123456']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['code']);
    expect(User::query()->count())->toBe(0);
})->with([
    'expired' => [fn () => OtpCode::factory()->expired()->create()],
    'already used' => [fn () => OtpCode::factory()->consumed()->create()],
]);

it('refuses a phone that was never sent a code', function () {
    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => '123456']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['code']);
});

it('refuses the same code a second time', function () {
    $otpCode = OtpCode::factory()->create();
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => $otpCode->phone, 'code' => '123456'])->assertOk();

    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => $otpCode->phone, 'code' => '123456']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['code']);
});

it('refuses an older code once a newer one has been requested', function () {
    OtpCode::factory()->consumed()->create([
        'phone' => '9647501234567',
        'code_hash' => Hash::make('111111'),
    ]);
    OtpCode::factory()->create(['phone' => '9647501234567']);

    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => '111111']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['code']);
});

it('refuses even the right code after 5 wrong tries', function () {
    $otpCode = OtpCode::factory()->create();

    foreach (range(1, 5) as $wrongTry) {
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => $otpCode->phone, 'code' => '000000'])
            ->assertUnprocessable();
    }

    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => $otpCode->phone, 'code' => '123456']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['code']);
    expect($otpCode->refresh()->attempts)->toBe(5)
        ->and(User::query()->count())->toBe(0);
});

it('accepts a new code after the old one ran out of tries', function () {
    $otpCode = OtpCode::factory()->create(['attempts' => 5]);
    OtpCode::factory()->create(['phone' => $otpCode->phone]);

    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => $otpCode->phone, 'code' => '123456']);

    $response->assertOk();
});

it('refuses a badly formed request', function (array $payload, string $field) {
    $response = $this->postJson('/api/v1/auth/otp/verify', $payload);

    $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([
    'missing phone' => [['code' => '123456'], 'phone'],
    'non-Iraqi phone' => [['phone' => '9715012345678', 'code' => '123456'], 'phone'],
    'array phone' => [['phone' => ['9647501234567'], 'code' => '123456'], 'phone'],
    'missing code' => [['phone' => '9647501234567'], 'code'],
    'short code' => [['phone' => '9647501234567', 'code' => '12345'], 'code'],
    'letters in code' => [['phone' => '9647501234567', 'code' => '12345a'], 'code'],
    'integer code' => [['phone' => '9647501234567', 'code' => 123456], 'code'],
]);

it('limits verify attempts for a phone from one IP to 10 a minute', function () {
    foreach (range(1, 10) as $request) {
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => '000000'])
            ->assertUnprocessable();
    }

    $response = $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => '000000']);

    $response->assertTooManyRequests()->assertHeader('Retry-After');
});

it('keeps the verify limit separate for each phone from one IP', function () {
    foreach (range(1, 10) as $request) {
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => '000000'])
            ->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9647509999999', 'code' => '000000'])
        ->assertUnprocessable();
});

it('does not let one IP lock another IP out of verifying a phone', function () {
    foreach (range(1, 11) as $request) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])
            ->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => '000000']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.2'])
        ->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => '000000'])
        ->assertUnprocessable();
});
