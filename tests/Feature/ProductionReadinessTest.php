<?php

use App\Services\LogOtpSender;
use App\Services\OtpiqOtpSender;
use App\Services\OtpSender;

it('answers the health checks without a token', function () {
    $this->getJson('/api/v1/ping')->assertOk();
    $this->get('/up')->assertOk();
    $this->getJson('/up')->assertOk()->assertExactJson(['status' => 'up']);
});

it('sends real WhatsApp messages everywhere except local development', function (string $environment, string $sender) {
    app()['env'] = $environment;

    expect(app(OtpSender::class))->toBeInstanceOf($sender);
})->with([
    'production' => ['production', OtpiqOtpSender::class],
    'local' => ['local', LogOtpSender::class],
]);

it('refuses messages from WebSocket clients unless told otherwise', function () {
    expect(config('reverb.apps.apps.0.accept_client_events_from'))->toBe('none');
});

it('keeps room in Reverb for a broadcast of the full top 50', function () {
    expect(config('reverb.servers.reverb.max_request_size'))->toBe(64_000);
});

it('expires login tokens after 30 days by default', function () {
    expect(config('sanctum.expiration'))->toBe(43_200);
});

it('answers a body over PHP\'s limit in the requested language', function (string $language, string $message) {
    $response = $this->withServerVariables(['CONTENT_LENGTH' => 1024 * 1024 * 1024])
        ->postJson('/api/v1/auth/otp/request', [], ['Accept-Language' => $language]);

    $response->assertStatus(413)->assertExactJson(['message' => $message]);
})->with([
    'Kurdish' => ['ckb', 'ئەم داواکارییە زۆر گەورەیە.'],
    'English' => ['en', 'This request is too large.'],
]);

it('keeps the views folder, because artisan optimize fails without it', function () {
    $this->artisan('view:cache')->assertSuccessful();
    $this->artisan('view:clear')->assertSuccessful();

    expect(resource_path('views/.gitkeep'))->toBeFile();
});
