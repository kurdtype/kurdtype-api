<?php

/**
 * Read config/cors.php the way a server with this .env value would.
 *
 * @return list<string>
 */
function corsOriginsWhenSetTo(string $origins): array
{
    $_ENV['CORS_ALLOWED_ORIGINS'] = $_SERVER['CORS_ALLOWED_ORIGINS'] = $origins;

    try {
        return (require config_path('cors.php'))['allowed_origins'];
    } finally {
        unset($_ENV['CORS_ALLOWED_ORIGINS'], $_SERVER['CORS_ALLOWED_ORIGINS']);
    }
}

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

it('stops allowing the dev server once production names only the real site', function () {
    config()->set('cors.allowed_origins', corsOriginsWhenSetTo('https://kurdtype.online'));

    // With one allowed origin the header always names it, so a browser on any
    // other site sees a mismatch and blocks the response.
    $this->getJson('/api/v1/ping', ['Origin' => 'http://localhost:5173'])
        ->assertHeader('Access-Control-Allow-Origin', 'https://kurdtype.online');
    $this->getJson('/api/v1/ping', ['Origin' => 'https://kurdtype.online'])
        ->assertHeader('Access-Control-Allow-Origin', 'https://kurdtype.online');
});

it('reads a list of origins with stray spaces and commas', function () {
    expect(corsOriginsWhenSetTo(' https://kurdtype.online , http://localhost:5173,'))
        ->toBe(['https://kurdtype.online', 'http://localhost:5173']);
});
