<?php

use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use App\Jobs\SendVerificationCode;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    fakeTurnstile();
    Queue::fake([SendVerificationCode::class]);
});

it('sends a reset code to an account', function (Closure $createUser, array $payload, CodeChannel $channel) {
    $createUser();

    $response = $this->postJson('/api/v1/auth/password/forgot', [...$payload, 'turnstile_token' => 'token']);

    $response->assertAccepted()->assertJsonPath('channel', $channel->value);
    expect(VerificationCode::query()->sole()->purpose)->toBe(CodePurpose::Reset);
    Queue::assertPushed(SendVerificationCode::class, fn (SendVerificationCode $job): bool => $job->purpose === CodePurpose::Reset
        && $job->channel === $channel);
})->with([
    'email account' => [fn () => User::factory()->withEmail('alwand@example.com')->create(), ['email' => 'alwand@example.com'], CodeChannel::Email],
    'phone account' => [fn () => User::factory()->create(['phone' => '9647501234567']), ['phone' => '9647501234567'], CodeChannel::Whatsapp],
    'account from before passwords' => [fn () => User::factory()->withoutPassword()->create(['phone' => '9647501234567']), ['phone' => '9647501234567'], CodeChannel::Whatsapp],
    'unconfirmed account' => [fn () => User::factory()->withEmail('alwand@example.com')->unverified()->create(), ['email' => 'alwand@example.com'], CodeChannel::Email],
]);

it('answers the same but sends nothing for an address without an account', function () {
    User::factory()->withEmail('alwand@example.com')->create();

    $withAccount = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'alwand@example.com', 'turnstile_token' => 'token']);
    $withoutAccount = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'nobody@example.com', 'turnstile_token' => 'token']);

    $withoutAccount->assertAccepted();
    expect($withoutAccount->json())->toBe($withAccount->json());
    Queue::assertPushedTimes(SendVerificationCode::class, 1);
});

it('keeps a pending sign-up code working when a reset code is sent', function () {
    User::factory()->withEmail('alwand@example.com')->unverified()->create();
    $signUpCode = VerificationCode::factory()->email('alwand@example.com')->create();

    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'alwand@example.com', 'turnstile_token' => 'token'])->assertAccepted();

    expect($signUpCode->refresh()->consumed_at)->toBeNull();
});

it('refuses a failed bot check', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'alwand@example.com', 'turnstile_token' => 'fail'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['turnstile_token']);
});
