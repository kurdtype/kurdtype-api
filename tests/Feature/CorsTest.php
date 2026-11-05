<?php

it('allows requests from a trusted origin', function (string $origin) {
    $response = $this->getJson('/api/v1/ping', ['Origin' => $origin]);

    $response->assertOk()->assertHeader('Access-Control-Allow-Origin', $origin);
})->with([
    'frontend dev server' => 'http://localhost:5173',
    'production site' => 'https://kurdtype.online',
]);

it('does not allow requests from an unknown origin', function () {
    $response = $this->getJson('/api/v1/ping', ['Origin' => 'https://evil.example']);

    $response->assertHeaderMissing('Access-Control-Allow-Origin');
});

it('returns 204 with the Authorization header allowed for a browser preflight', function () {
    $response = $this->withHeaders([
        'Origin' => 'https://kurdtype.online',
        'Access-Control-Request-Method' => 'GET',
        'Access-Control-Request-Headers' => 'authorization',
    ])->options('/api/v1/ping');

    $response->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'https://kurdtype.online')
        ->assertHeader('Access-Control-Allow-Headers', 'authorization');
});

it('exposes the rate limit headers to the browser', function () {
    $response = $this->getJson('/api/v1/ping', ['Origin' => 'https://kurdtype.online']);

    $response->assertOk()->assertHeader(
        'Access-Control-Expose-Headers',
        'Retry-After, X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset',
    );
});

it('lets the browser cache a preflight for two hours', function () {
    $response = $this->withHeaders([
        'Origin' => 'https://kurdtype.online',
        'Access-Control-Request-Method' => 'GET',
    ])->options('/api/v1/ping');

    $response->assertNoContent()->assertHeader('Access-Control-Max-Age', '7200');
});
