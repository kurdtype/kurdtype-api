<?php

use App\Exceptions\OtpDeliveryRefused;
use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use App\Jobs\SendVerificationCode;
use App\Mail\VerificationCodeMail;
use App\Services\OtpSender;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

function whatsappJob(): SendVerificationCode
{
    return new SendVerificationCode('9647501234567', CodeChannel::Whatsapp, CodePurpose::Verify, '482913', 'ckb');
}

it('sends the code to OTPIQ over WhatsApp', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['smsId' => 'sms-1'], 201)]);
    $job = (whatsappJob())->withFakeQueueInteractions();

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
    $job = (whatsappJob())->withFakeQueueInteractions();

    expect(fn () => $job->handle(app(OtpSender::class)))->toThrow(RuntimeException::class, 'OTPIQ failed with HTTP 503.');

    $job->assertNotFailed();
});

it('throws on a connection failure so the queue tries again', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::failedConnection()]);
    $job = (whatsappJob())->withFakeQueueInteractions();

    expect(fn () => $job->handle(app(OtpSender::class)))->toThrow(ConnectionException::class);

    $job->assertNotFailed();
});

it('fails without retrying and reports why when OTPIQ refuses the message', function (array $body, string $reason) {
    Exceptions::fake([OtpDeliveryRefused::class]);
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response($body, 400)]);
    $job = (whatsappJob())->withFakeQueueInteractions();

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
    $job = whatsappJob();

    try {
        $job->handle(app(OtpSender::class));
        $this->fail('The job should have thrown.');
    } catch (RuntimeException $exception) {
        expect($exception->getTraceAsString())->not->toContain('482913');
    } finally {
        ini_set('zend.exception_ignore_args', (string) $previousSetting);
    }
});

it('keeps the code out of the queue table and stops retrying after 5 minutes', function () {
    $this->freezeTime();
    config(['queue.default' => 'database']);

    SendVerificationCode::dispatch('9647501234567', CodeChannel::Whatsapp, CodePurpose::Verify, '482913', 'ckb');

    $payload = DB::table('jobs')->sole()->payload;
    expect($payload)->not->toContain('482913')
        ->and($payload)->not->toContain('9647501234567')
        ->and(json_decode($payload, true)['retryUntil'])->toBe(now()->addMinutes(5)->timestamp);
});

it('logs the code and never calls OTPIQ in the local environment', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['smsId' => 'sms-1'], 201)]);
    Log::spy();
    $this->app['env'] = 'local';

    (whatsappJob())->handle(app(OtpSender::class));

    Http::assertNothingSent();
    Log::shouldHaveReceived('info')->once()->with('OTP code for 9647501234567: 482913');
});

it('sends through OTPIQ and never logs the code in production', function () {
    Http::fake(['https://api.otpiq.com/api/sms' => Http::response(['smsId' => 'sms-1'], 201)]);
    Log::spy();
    $this->app['env'] = 'production';

    (whatsappJob())->handle(app(OtpSender::class));

    Http::assertSentCount(1);
    Log::shouldNotHaveReceived('info');
});

it('emails the code in the language it was asked for and never calls OTPIQ', function (string $locale, string $subject) {
    Mail::fake();
    Http::fake();
    $job = (new SendVerificationCode('alwand@example.com', CodeChannel::Email, CodePurpose::Verify, '482913', $locale))->withFakeQueueInteractions();

    $job->handle(app(OtpSender::class));

    $job->assertNotFailed();
    Http::assertNothingSent();
    Mail::assertSent(VerificationCodeMail::class, fn (VerificationCodeMail $mail): bool => $mail->hasTo('alwand@example.com')
        && $mail->locale === $locale
        && $mail->code === '482913');
    $mail = Mail::sent(VerificationCodeMail::class)->sole();
    $mail->locale($locale);
    app()->setLocale($locale);
    expect($mail->envelope()->subject)->toBe($subject);
})->with([
    'English' => ['en', '482913 is your KurdType code'],
    'Kurdish' => ['ckb', '482913 کۆدی KurdType ـەکەتە'],
]);

it('writes the email right to left in Kurdish and left to right in English', function (string $locale, string $direction, string $heading) {
    app()->setLocale($locale);

    $mail = new VerificationCodeMail('482913', CodePurpose::Reset);

    $mail->assertSeeInHtml('dir="'.$direction.'"', false)
        ->assertSeeInHtml('482913')
        ->assertSeeInHtml($heading)
        ->assertSeeInText('482913');
})->with([
    'Kurdish' => ['ckb', 'rtl', 'وشەی نهێنییەکەت بگۆڕە'],
    'English' => ['en', 'ltr', 'Reset your password'],
]);

it('throws when the email cannot be sent so the queue tries again', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Resend is down'));
    $job = (new SendVerificationCode('alwand@example.com', CodeChannel::Email, CodePurpose::Verify, '482913', 'en'))->withFakeQueueInteractions();

    expect(fn () => $job->handle(app(OtpSender::class)))->toThrow(RuntimeException::class, 'Resend is down');

    $job->assertNotFailed();
});
