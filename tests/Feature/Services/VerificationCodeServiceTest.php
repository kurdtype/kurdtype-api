<?php

use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use App\Jobs\SendVerificationCode;
use App\Models\VerificationCode;
use App\Services\VerificationCodeService;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake([SendVerificationCode::class]);
});

/**
 * Send one code to a made-up address from an IP.
 */
function sendCode(int $number, string $ip = '203.0.113.1'): void
{
    app(VerificationCodeService::class)->send("person{$number}@example.com", CodeChannel::Email, CodePurpose::Verify, $ip);
}

it('stores only a hash of the code and queues the code itself', function () {
    $this->freezeSecond();

    app(VerificationCodeService::class)->send('alwand@example.com', CodeChannel::Email, CodePurpose::Reset, '203.0.113.1');

    $code = VerificationCode::query()->sole();
    expect($code->expires_at->equalTo(now()->addMinutes(10)))->toBeTrue()
        ->and($code->ip)->toBe('203.0.113.1')
        ->and($code->purpose)->toBe(CodePurpose::Reset);
    Queue::assertPushed(SendVerificationCode::class, fn (SendVerificationCode $job): bool => preg_match('/^[0-9]{6}$/', $job->code) === 1
        && $code->code_hash !== $job->code
        && Hash::check($job->code, $code->code_hash));
});

it('limits an IP to 200 codes an hour, then lets it send again', function () {
    foreach (range(1, 200) as $number) {
        sendCode($number);
    }

    expect(fn () => sendCode(201))->toThrow(ThrottleRequestsException::class);
    expect(VerificationCode::query()->count())->toBe(200);

    $this->travel(61)->minutes();
    sendCode(202);
    expect(VerificationCode::query()->count())->toBe(201);
});

it('keeps the IP limit separate for each IPv4 address', function () {
    foreach (range(1, 200) as $number) {
        sendCode($number, '203.0.113.1');
    }

    sendCode(201, '203.0.113.2');

    expect(VerificationCode::query()->count())->toBe(201);
});

it('counts a whole IPv6 /64 as one address', function () {
    foreach (range(1, 200) as $number) {
        sendCode($number, '2001:db8:1:2::'.dechex($number));
    }

    expect(fn () => sendCode(201, '2001:db8:1:2:ffff::1'))->toThrow(ThrottleRequestsException::class);

    sendCode(202, '2001:db8:1:3::1');
    expect(VerificationCode::query()->count())->toBe(201);
});

it('stops the whole site at 300 codes an hour and logs it', function () {
    Log::spy();

    foreach (range(1, 300) as $number) {
        sendCode($number, '10.0.'.intdiv($number, 100).'.'.($number % 100));
    }

    expect(fn () => sendCode(301, '198.51.100.1'))->toThrow(ThrottleRequestsException::class);
    Log::shouldHaveReceived('error')->once();
    Queue::assertPushedTimes(SendVerificationCode::class, 300);
});

it('refuses to send to an address locked by wrong codes', function () {
    $service = app(VerificationCodeService::class);
    $service->send('alwand@example.com', CodeChannel::Email, CodePurpose::Verify, '203.0.113.1');

    foreach (range(1, 20) as $wrongTry) {
        $service->check('alwand@example.com', CodePurpose::Verify, '000000');
    }

    expect(fn () => $service->send('alwand@example.com', CodeChannel::Email, CodePurpose::Reset, '203.0.113.1'))
        ->toThrow(ThrottleRequestsException::class);
});

it('keeps codes for different purposes apart', function () {
    $service = app(VerificationCodeService::class);
    VerificationCode::factory()->email('alwand@example.com')->create();
    VerificationCode::factory()->email('alwand@example.com')->reset()->create();

    expect($service->check('alwand@example.com', CodePurpose::Reset, '123456'))->toBeTrue()
        ->and($service->check('alwand@example.com', CodePurpose::Verify, '123456'))->toBeTrue()
        ->and($service->check('alwand@example.com', CodePurpose::Verify, '123456'))->toBeFalse();
});
