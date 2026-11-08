<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Make Cloudflare publish these ranges.
 *
 * @param  list<string>  $ranges
 */
function cloudflarePublishes(array $ranges): void
{
    $isV6 = fn (string $range): bool => str_contains($range, ':');

    Http::fake([
        'www.cloudflare.com/ips-v4' => Http::response(implode("\n", array_filter($ranges, fn ($range) => ! $isV6($range)))),
        'www.cloudflare.com/ips-v6' => Http::response(implode("\n", array_filter($ranges, $isV6))),
    ]);
}

it('passes when the list matches what Cloudflare publishes', function () {
    Log::spy();
    cloudflarePublishes(config('trustedproxy.proxies'));

    $this->artisan('cloudflare:check-ranges')->assertSuccessful();

    Log::shouldNotHaveReceived('error');
});

it('fails and logs when Cloudflare adds or drops a range', function () {
    Log::spy();
    $published = array_slice(config('trustedproxy.proxies'), 1);
    $published[] = '192.0.2.0/24';
    cloudflarePublishes($published);

    $this->artisan('cloudflare:check-ranges')->assertFailed();

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context === [
        'missing' => ['192.0.2.0/24'],
        'outdated' => ['173.245.48.0/20'],
    ]);
});

it('does not mistake a failed download for a change', function (Closure $answer) {
    Log::spy();
    Http::fake(['www.cloudflare.com/*' => $answer]);

    $this->artisan('cloudflare:check-ranges')->assertFailed();

    Log::shouldHaveReceived('warning')->once();
    Log::shouldNotHaveReceived('error');
})->with([
    'server error' => fn () => fn () => Http::response('', 500),
    'an error page' => fn () => fn () => Http::response('<html>Sorry</html>'),
    'an empty answer' => fn () => fn () => Http::response(''),
    'no connection' => fn () => fn () => throw new ConnectionException('Timed out.'),
]);

it('runs the housekeeping commands every day', function (string $command) {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event): bool => str_contains((string) $event->command, $command));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 0 * * *');
})->with(['cloudflare:check-ranges', 'sanctum:prune-expired', 'queue:prune-failed']);
