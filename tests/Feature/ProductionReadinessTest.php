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
