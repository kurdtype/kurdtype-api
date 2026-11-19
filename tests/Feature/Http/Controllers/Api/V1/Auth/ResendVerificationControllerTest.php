<?php

use App\Enums\CodePurpose;
use App\Jobs\SendVerificationCode;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    fakeTurnstile();
    Queue::fake([SendVerificationCode::class]);
});

it('sends a new code to an unconfirmed account and retires the old one', function () {
    User::factory()->withEmail('alwand@example.com')->unverified()->create();
    $oldCode = VerificationCode::factory()->email('alwand@example.com')->create();

    $response = $this->postJson('/api/v1/auth/verify/resend', ['email' => 'alwand@example.com', 'turnstile_token' => 'token']);

    $response->assertAccepted()->assertJsonPath('channel', 'email');
    expect($oldCode->refresh()->consumed_at)->not->toBeNull();
    Queue::assertPushed(SendVerificationCode::class, fn (SendVerificationCode $job): bool => $job->purpose === CodePurpose::Verify);
});

it('answers the same but sends nothing when there is no unconfirmed account', function (Closure $existing) {
    $existing();
    User::factory()->withEmail('pending@example.com')->unverified()->create();

    $nothingToSend = $this->postJson('/api/v1/auth/verify/resend', ['email' => 'alwand@example.com', 'turnstile_token' => 'token']);
    $sent = $this->postJson('/api/v1/auth/verify/resend', ['email' => 'pending@example.com', 'turnstile_token' => 'token']);

    $nothingToSend->assertAccepted();
    expect($nothingToSend->json())->toBe($sent->json());
    Queue::assertPushedTimes(SendVerificationCode::class, 1);
})->with([
    'no account' => [fn () => null],
    'a confirmed account' => [fn () => User::factory()->withEmail('alwand@example.com')->create()],
]);

it('refuses a failed bot check', function () {
    $this->postJson('/api/v1/auth/verify/resend', ['email' => 'alwand@example.com', 'turnstile_token' => 'fail'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['turnstile_token']);
});
