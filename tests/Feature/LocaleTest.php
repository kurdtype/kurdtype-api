<?php

use App\Jobs\SendOtpCode;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

/*
 * The test client sends "Accept-Language: en-us,en;q=0.5" unless told otherwise,
 * so a request without a language has to blank that header.
 */

it('answers validation errors in Kurdish by default', function () {
    $response = $this->withHeader('Accept-Language', '')
        ->postJson('/api/v1/auth/otp/request', ['phone' => '123']);

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'ژمارەی مۆبایل دەبێت ژمارەیەکی عێراقی بێت و بە 9647 دەست پێ بکات.');
});

it('answers validation errors in English on request', function () {
    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson('/api/v1/auth/otp/request', ['phone' => '123']);

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'The phone must be an Iraqi mobile number starting with 9647.');
});

it('translates every part of a message with several validation errors', function () {
    $response = $this->withHeader('Accept-Language', 'ckb')->postJson('/api/v1/auth/otp/verify', []);

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'خانەی ژمارەی مۆبایل پێویستە. (و 1 هەڵەی تر)')
        ->assertJsonPath('errors.code', ['خانەی کۆد پێویستە.']);
});

it('picks the language from the Accept-Language header', function (string $header, string $expectedMessage) {
    $response = $this->withHeader('Accept-Language', $header)->getJson('/api/v1/me');

    $response->assertUnauthorized()->assertExactJson(['message' => $expectedMessage]);
})->with([
    'Kurdish' => ['ckb', 'پێویستە بچیتە ژوورەوە.'],
    'English' => ['en', 'Unauthenticated.'],
    'browser English' => ['en-US,en;q=0.9', 'Unauthenticated.'],
    'a language we do not speak' => ['fr', 'پێویستە بچیتە ژوورەوە.'],
]);

it('answers a wrong code in Kurdish', function () {
    $otpCode = OtpCode::factory()->create();

    $response = $this->withHeader('Accept-Language', 'ckb')
        ->postJson('/api/v1/auth/otp/verify', ['phone' => $otpCode->phone, 'code' => '000000']);

    $response->assertUnprocessable()->assertExactJson([
        'message' => 'کۆدەکە هەڵەیە یان بەسەرچووە.',
        'errors' => ['code' => ['کۆدەکە هەڵەیە یان بەسەرچووە.']],
    ]);
});

it('answers the rate limit in the requested language', function (string $language, string $expectedMessage) {
    foreach (range(1, 10) as $request) {
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => '000000']);
    }

    $response = $this->withHeader('Accept-Language', $language)
        ->postJson('/api/v1/auth/otp/verify', ['phone' => '9647501234567', 'code' => '000000']);

    $response->assertTooManyRequests()->assertExactJson(['message' => $expectedMessage]);
})->with([
    'Kurdish' => ['ckb', 'هەوڵی زۆرت دا. تکایە کەمێک چاوەڕێ بکە.'],
    'English' => ['en', 'Too Many Attempts.'],
]);

it('confirms a sent code in the requested language', function (string $language, string $expectedMessage) {
    Queue::fake([SendOtpCode::class]);

    $response = $this->withHeader('Accept-Language', $language)
        ->postJson('/api/v1/auth/otp/request', ['phone' => '9647501234567']);

    $response->assertAccepted()->assertJsonPath('message', $expectedMessage);
})->with([
    'Kurdish' => ['ckb', 'کۆدەکە لە واتسئاپ نێردرا.'],
    'English' => ['en', 'Code sent on WhatsApp.'],
]);

it('explains a bad username in the requested language', function (string $language, string $expectedMessage) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', $language)->patchJson('/api/v1/me', ['username' => 'a b']);

    $response->assertUnprocessable()->assertJsonPath('errors.username', [$expectedMessage]);
})->with([
    'Kurdish' => ['ckb', 'ناوی بەکارهێنەر دەبێت 3 تا 20 نووسە بێت: پیتی کوردی، پیتی لاتینی، ژمارە و _.'],
    'English' => ['en', 'The username must be 3 to 20 characters: Kurdish or Latin letters, digits and _.'],
]);

it('answers 404 and 405 in the requested language', function (string $language, string $notFound, string $notAllowed) {
    $this->withHeader('Accept-Language', $language)
        ->getJson('/api/v1/nothing-here')
        ->assertNotFound()
        ->assertExactJson(['message' => $notFound]);

    $this->withHeader('Accept-Language', $language)
        ->deleteJson('/api/v1/me')
        ->assertMethodNotAllowed()
        ->assertExactJson(['message' => $notAllowed]);
})->with([
    'Kurdish' => ['ckb', 'نەدۆزرایەوە.', 'ئەم جۆرە داواکارییە ڕێگەپێدراو نییە.'],
    'English' => ['en', 'Not found.', 'Method not allowed.'],
]);

it('answers a server error in the requested language without its details', function (string $language, string $expectedMessage) {
    Exceptions::fake();
    config(['app.debug' => false]);
    Route::get('/api/v1/broken', fn () => throw new RuntimeException('Secret detail'));

    $response = $this->withHeader('Accept-Language', $language)->getJson('/api/v1/broken');

    $response->assertInternalServerError()->assertExactJson(['message' => $expectedMessage]);
})->with([
    'Kurdish' => ['ckb', 'هەڵەیەک لە ڕاژەکار ڕوویدا.'],
    'English' => ['en', 'Server error.'],
]);
