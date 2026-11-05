<?php

use App\Jobs\SendOtpCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

it('sends the code to OTPIQ over WhatsApp', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['smsId' => 'sms-1'], 201)]);
    $job = (new SendOtpCode('9647501234567', '482913'))->withFakeQueueInteractions();

    $job->handle();

    $job->assertNotFailed();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://api.otpiq.com/api/sms'
        && $request->hasHeader('Authorization', 'Bearer test-key')
        && $request->data() === [
            'phoneNumber' => '9647501234567',
            'smsType' => 'verification',
            'verificationCode' => '482913',
            'provider' => 'whatsapp',
        ]);
});

it('throws on a server error so the queue tries again', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['message' => 'Oops'], 503)]);
    $job = (new SendOtpCode('9647501234567', '482913'))->withFakeQueueInteractions();

    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'OTPIQ failed with HTTP 503.');

    $job->assertNotFailed();
});

it('throws on a connection failure so the queue tries again', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::failedConnection()]);
    $job = (new SendOtpCode('9647501234567', '482913'))->withFakeQueueInteractions();

    expect(fn () => $job->handle())->toThrow(ConnectionException::class);

    $job->assertNotFailed();
});

it('fails without retrying when OTPIQ refuses the message', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['message' => 'Insufficient credit'], 400)]);
    $job = (new SendOtpCode('9647501234567', '482913'))->withFakeQueueInteractions();

    $job->handle();

    $job->assertFailedWith(new RuntimeException('OTPIQ refused the message with HTTP 400: Insufficient credit'));
});

it('keeps the code out of the queue table and stops retrying after 3 minutes', function () {
    $this->freezeTime();
    config(['queue.default' => 'database']);

    SendOtpCode::dispatch('9647501234567', '482913');

    $payload = DB::table('jobs')->sole()->payload;
    expect($payload)->not->toContain('482913')
        ->and($payload)->not->toContain('9647501234567')
        ->and(json_decode($payload, true)['retryUntil'])->toBe(now()->addMinutes(3)->timestamp);
});

it('logs the code instead of sending it in local pretend mode', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['smsId' => 'sms-1'], 201)]);
    Log::spy();
    config(['services.otpiq.pretend' => true]);
    $this->app['env'] = 'local';

    (new SendOtpCode('9647501234567', '482913'))->handle();

    Http::assertNothingSent();
    Log::shouldHaveReceived('info')->once()->with('OTP code for 9647501234567: 482913');
});

it('never pretends outside the local environment', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['smsId' => 'sms-1'], 201)]);
    Log::spy();
    config(['services.otpiq.pretend' => true]);
    $this->app['env'] = 'production';

    (new SendOtpCode('9647501234567', '482913'))->handle();

    Http::assertSentCount(1);
    Log::shouldNotHaveReceived('info');
});
