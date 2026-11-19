<?php

use App\Jobs\SendVerificationCode;
use App\Models\User;
use App\Models\VerificationCode;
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
        ->postJson('/api/v1/auth/verify', ['phone' => '123', 'code' => '123456']);

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'ژمارەی مۆبایل دەبێت ژمارەیەکی عێراقی بێت و بە 9647 دەست پێ بکات.');
});

it('answers validation errors in English on request', function () {
    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson('/api/v1/auth/verify', ['phone' => '123', 'code' => '123456']);

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'The phone must be an Iraqi mobile number starting with 9647.');
});

it('translates every part of a message with several validation errors', function () {
    $response = $this->withHeader('Accept-Language', 'ckb')->postJson('/api/v1/auth/verify', ['phone' => '9647501234567']);

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'خانەی کۆد پێویستە.')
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
    $verificationCode = VerificationCode::factory()->create();

    $response = $this->withHeader('Accept-Language', 'ckb')
        ->postJson('/api/v1/auth/verify', ['phone' => $verificationCode->destination, 'code' => '000000']);

    $response->assertUnprocessable()->assertExactJson([
        'message' => 'کۆدەکە هەڵەیە یان بەسەرچووە.',
        'errors' => ['code' => ['کۆدەکە هەڵەیە یان بەسەرچووە.']],
    ]);
});

it('answers the rate limit in the requested language', function (string $language, string $expectedMessage) {
    foreach (range(1, 10) as $request) {
        $this->postJson('/api/v1/auth/verify', ['phone' => '9647501234567', 'code' => '000000']);
    }

    $response = $this->withHeader('Accept-Language', $language)
        ->postJson('/api/v1/auth/verify', ['phone' => '9647501234567', 'code' => '000000']);

    $response->assertTooManyRequests()->assertExactJson(['message' => $expectedMessage]);
})->with([
    'Kurdish' => ['ckb', 'هەوڵی زۆرت دا. تکایە کەمێک چاوەڕێ بکە.'],
    'English' => ['en', 'Too Many Attempts.'],
]);

it('confirms a sent code in the requested language', function (string $language, string $expectedMessage) {
    Queue::fake([SendVerificationCode::class]);
    fakeTurnstile();

    $response = $this->withHeader('Accept-Language', $language)
        ->postJson('/api/v1/auth/password/forgot', ['phone' => '9647501234567', 'turnstile_token' => 'token']);

    $response->assertAccepted()->assertJsonPath('message', $expectedMessage);
})->with([
    'Kurdish' => ['ckb', 'کۆدێکمان لە واتسئاپ بۆ نارد.'],
    'English' => ['en', 'We sent a code on WhatsApp.'],
]);

it('explains a bad username in the requested language', function (string $language, string $expectedMessage) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', $language)->patchJson('/api/v1/me', ['username' => 'a b']);

    $response->assertUnprocessable()->assertJsonPath('errors.username', [$expectedMessage]);
})->with([
    'Kurdish' => ['ckb', 'ناوی بەکارهێنەر دەبێت 3 تا 20 نووسە بێت، یان پیتی کوردی یان پیتی لاتینی (نەک هەردووکیان)، لەگەڵ ژمارە و _، و لانیکەم یەک پیتی تێدا بێت.'],
    'English' => ['en', 'The username must be 3 to 20 characters, either Kurdish letters or Latin letters (not both), with digits and _ allowed and at least one letter.'],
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
