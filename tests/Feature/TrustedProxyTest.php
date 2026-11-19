<?php

use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

const CLOUDFLARE_EDGE = '173.245.48.1';
const CLOUDFLARE_EDGE_V6 = '2400:cb00::1';
const VISITOR = '203.0.113.7';
const OUTSIDER = '198.51.100.9';

beforeEach(function () {
    Route::get('/test-request-info', fn (Request $request) => [
        'ip' => $request->ip(),
        'host' => $request->getHost(),
        'scheme' => $request->getScheme(),
    ]);
});

/**
 * Call the test route as if the connection came from the given address.
 *
 * @param  array<string, string>  $headers
 */
function requestFrom(string $connectingAddress, array $headers): array
{
    return test()->withServerVariables(['REMOTE_ADDR' => $connectingAddress])
        ->getJson('/test-request-info', $headers)
        ->json();
}

it('finds the visitor behind Cloudflare', function (string $edge) {
    expect(requestFrom($edge, ['X-Forwarded-For' => VISITOR])['ip'])->toBe(VISITOR);
})->with([
    'IPv4 edge' => CLOUDFLARE_EDGE,
    'IPv6 edge' => CLOUDFLARE_EDGE_V6,
]);

it('ignores addresses a visitor adds in front of the one Cloudflare appends', function () {
    $forwardedFor = '1.2.3.4, 5.6.7.8, '.VISITOR;

    expect(requestFrom(CLOUDFLARE_EDGE, ['X-Forwarded-For' => $forwardedFor])['ip'])->toBe(VISITOR);
});

it('ignores X-Forwarded-For from anyone who is not Cloudflare', function () {
    expect(requestFrom(OUTSIDER, ['X-Forwarded-For' => VISITOR])['ip'])->toBe(OUTSIDER);
});

it('ignores the other forwarded headers even from Cloudflare', function () {
    $info = requestFrom(CLOUDFLARE_EDGE, [
        'X-Forwarded-For' => VISITOR,
        'X-Forwarded-Host' => 'evil.example',
        'X-Forwarded-Proto' => 'https',
    ]);

    expect($info['host'])->toBe('localhost')->and($info['scheme'])->toBe('http');
});

it('keeps counting towards the IP limit when a visitor changes a spoofed address', function () {
    Queue::fake();
    fakeTurnstile();
    User::factory()->create(['phone' => '9647501234567']);
    RateLimiter::increment('codes-sent-per-ip:'.VISITOR, 3600, VerificationCode::MAX_SENDS_PER_IP_PER_HOUR);

    $response = $this->withServerVariables(['REMOTE_ADDR' => CLOUDFLARE_EDGE])->postJson(
        '/api/v1/auth/password/forgot',
        ['phone' => '9647501234567', 'turnstile_token' => 'token'],
        ['X-Forwarded-For' => '9.9.9.9, '.VISITOR],
    );

    $response->assertTooManyRequests();
});

it('never trusts every address', function () {
    expect(config('trustedproxy.proxies'))->toBeArray()->not->toBeEmpty()
        ->not->toContain('*', '**', '0.0.0.0/0', '::/0');
});
