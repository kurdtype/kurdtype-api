<?php

use App\Jobs\SendOtpCode;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

it('stores only a hash of the code and queues the code for sending', function () {
    Queue::fake([SendOtpCode::class]);
    $this->freezeTime();

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567']);

    $response->assertAccepted()->assertExactJson([
        'message' => 'Code sent on WhatsApp.',
        'expires_in' => 300,
        'resend_after' => 60,
    ]);

    $otpCode = OtpCode::query()->sole();
    expect($otpCode->phone)->toBe('9647501234567')
        ->and($otpCode->attempts)->toBe(0)
        ->and($otpCode->consumed_at)->toBeNull()
        ->and($otpCode->expires_at->timestamp)->toBe(now()->addSeconds(300)->timestamp)
        ->and($otpCode->ip)->toBe('127.0.0.1');

    Queue::assertPushed(SendOtpCode::class, fn (SendOtpCode $job): bool => $job->phone === '9647501234567'
        && preg_match('/^[0-9]{6}$/', $job->code) === 1
        && $otpCode->code_hash !== $job->code
        && Hash::check($job->code, $otpCode->code_hash));
});

it('answers the same whether or not the number has an account', function () {
    Queue::fake([SendOtpCode::class]);
    $existingUser = User::factory()->create();

    $forExistingUser = $this->postJson('/api/v1/auth/otp/request', ['phone' => $existingUser->phone]);
    $forNewNumber = $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567']);

    $forExistingUser->assertAccepted();
    $forNewNumber->assertAccepted();
    expect($forExistingUser->json())->toBe($forNewNumber->json());
});

it('retires the earlier code when a new one is requested', function () {
    Queue::fake([SendOtpCode::class]);
    $earlierCode = OtpCode::factory()->create(['phone' => '9647501234567']);

    $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567'])->assertAccepted();

    expect($earlierCode->refresh()->consumed_at)->not->toBeNull()
        ->and(OtpCode::query()->whereNull('consumed_at')->count())->toBe(1);
});

it('refuses a phone that is not an Iraqi mobile number before anything is sent', function (mixed $phone) {
    Queue::fake([SendOtpCode::class]);

    $response = $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone]);

    $response->assertUnprocessable()->assertJsonValidationErrors(['phone']);
    expect(OtpCode::query()->count())->toBe(0);
    Queue::assertNotPushed(SendOtpCode::class);
})->with([
    'missing' => [null],
    'plus prefix' => ['+9647501234567'],
    'leading zero' => ['07501234567'],
    'landline' => ['9641234567890'],
    'other country' => ['9715012345678'],
    'too short' => ['964750123456'],
    'too long' => ['96475012345678'],
    'letters' => ['964750123456a'],
    'integer' => [9647501234567],
    'array' => [['9647501234567']],
]);

it('limits a phone to 3 codes a minute', function () {
    Queue::fake([SendOtpCode::class]);

    foreach (range(1, 3) as $request) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567'])->assertAccepted();
    }

    $response = $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567']);

    $response->assertTooManyRequests()->assertHeader('Retry-After');
    expect(OtpCode::query()->count())->toBe(3);
});

it('limits a phone even when each request comes from a different IP', function () {
    Queue::fake([SendOtpCode::class]);

    foreach (range(1, 3) as $request) {
        $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$request}"])
            ->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567'])
            ->assertAccepted();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.4'])
        ->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567'])
        ->assertTooManyRequests();
});

it('limits a phone to 10 codes an hour', function () {
    Queue::fake([SendOtpCode::class]);

    foreach (range(1, 10) as $request) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567'])->assertAccepted();
        $this->travel(61)->seconds();
    }

    $response = $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567']);

    $response->assertTooManyRequests()->assertHeader('Retry-After');
});

it('limits an IP to 200 codes an hour across different phones', function () {
    Queue::fake([SendOtpCode::class]);

    foreach (range(1, 200) as $request) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501'.sprintf('%06d', $request)])
            ->assertAccepted();
    }

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson('/api/v1/auth/otp/request', ['phone' => '9647509999999']);

    $response->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertExactJson(['message' => 'Too Many Attempts.']);
    expect(OtpCode::query()->count())->toBe(200);
    Queue::assertPushedTimes(SendOtpCode::class, 200);
});

it('holds the IP limit for an hour and then lets the IP send again', function () {
    Queue::fake([SendOtpCode::class]);

    foreach (range(1, 200) as $request) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501'.sprintf('%06d', $request)])
            ->assertAccepted();
    }

    $this->travel(59)->minutes();
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647509999999'])->assertTooManyRequests();

    $this->travel(2)->minutes();
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647509999999'])->assertAccepted();
});

it('does not count a request towards the IP limit when no code could be issued', function () {
    Exceptions::fake();
    $this->mock(OtpService::class)->shouldReceive('issue')->andThrow(new RuntimeException('Database is down'));

    foreach (range(1, 201) as $request) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501'.sprintf('%06d', $request)])
            ->assertInternalServerError();
    }
});

it('keeps the IP limit separate for each IP', function () {
    Queue::fake([SendOtpCode::class]);

    foreach (range(1, 200) as $request) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])
            ->postJson('/api/v1/auth/otp/request', ['phone' => '9647501'.sprintf('%06d', $request)])
            ->assertAccepted();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.2'])
        ->postJson('/api/v1/auth/otp/request', ['phone' => '9647509999999'])
        ->assertAccepted();
});

it('does not count invalid requests towards the IP limit', function () {
    Queue::fake([SendOtpCode::class]);

    foreach (range(1, 201) as $request) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => 'not-a-phone'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567'])->assertAccepted();
});

it('does not count requests refused by a phone limit towards the IP limit', function () {
    Queue::fake([SendOtpCode::class]);

    foreach (range(1, 3) as $request) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567'])->assertAccepted();
    }

    foreach (range(1, 50) as $request) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567'])->assertTooManyRequests();
    }

    foreach (range(1, 197) as $request) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647502'.sprintf('%06d', $request)])
            ->assertAccepted();
    }

    $this->postJson('/api/v1/auth/otp/request', ['phone' => '9647509999999'])->assertTooManyRequests();
});

it('does not put requests without a phone in one shared limit', function () {
    foreach (range(1, 4) as $request) {
        $this->postJson('/api/v1/auth/otp/request', [])->assertUnprocessable();
    }
});
