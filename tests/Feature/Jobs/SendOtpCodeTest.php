<?php

use App\Exceptions\OtpDeliveryRefused;
use App\Jobs\SendOtpCode;
use App\Services\OtpSender;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

it('sends the code to OTPIQ over WhatsApp', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['smsId' => 'sms-1'], 201)]);
    $job = (new SendOtpCode('9647501234567', '482913'))->withFakeQueueInteractions();

    $job->handle(app(OtpSender::class));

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

    expect(fn () => $job->handle(app(OtpSender::class)))->toThrow(RuntimeException::class, 'OTPIQ failed with HTTP 503.');

    $job->assertNotFailed();
});

it('throws on a connection failure so the queue tries again', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::failedConnection()]);
    $job = (new SendOtpCode('9647501234567', '482913'))->withFakeQueueInteractions();

    expect(fn () => $job->handle(app(OtpSender::class)))->toThrow(ConnectionException::class);

    $job->assertNotFailed();
});

it('fails without retrying and reports why when OTPIQ refuses the message', function (array $body, string $reason) {
    Exceptions::fake([OtpDeliveryRefused::class]);
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response($body, 400)]);
    $job = (new SendOtpCode('9647501234567', '482913'))->withFakeQueueInteractions();

    $job->handle(app(OtpSender::class));

    $job->assertFailedWith(new OtpDeliveryRefused("OTPIQ refused the message with HTTP 400: {$reason}"));
    Exceptions::assertReported(OtpDeliveryRefused::class);
})->with([
    'the error field OTPIQ documents' => [['error' => 'Insufficient credit'], 'Insufficient credit'],
    'a message field' => [['message' => 'Bad request'], 'Bad request'],
    'a reason that is not text' => [['message' => ['Bad request']], 'no reason given'],
    'no reason' => [[], 'no reason given'],
]);

it('keeps the code out of exception traces', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response([], 503)]);
    $previousSetting = ini_set('zend.exception_ignore_args', '0');
    $job = new SendOtpCode('9647501234567', '482913');

    try {
        $job->handle(app(OtpSender::class));
        $this->fail('The job should have thrown.');
    } catch (RuntimeException $exception) {
        expect($exception->getTraceAsString())->not->toContain('482913');
    } finally {
        ini_set('zend.exception_ignore_args', (string) $previousSetting);
    }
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

it('logs the code and never calls OTPIQ in the local environment', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['smsId' => 'sms-1'], 201)]);
    Log::spy();
    $this->app['env'] = 'local';

    (new SendOtpCode('9647501234567', '482913'))->handle(app(OtpSender::class));

    Http::assertNothingSent();
    Log::shouldHaveReceived('info')->once()->with('OTP code for 9647501234567: 482913');
});

it('sends through OTPIQ and never logs the code in production', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['smsId' => 'sms-1'], 201)]);
    Log::spy();
    $this->app['env'] = 'production';

    (new SendOtpCode('9647501234567', '482913'))->handle(app(OtpSender::class));

    Http::assertSentCount(1);
    Log::shouldNotHaveReceived('info');
});
