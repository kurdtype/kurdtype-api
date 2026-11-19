<?php

use App\Services\VisitorCounter;
use Illuminate\Support\Facades\Redis;

it('counts a visit without storing the IP', function () {
    $this->travelTo('2026-11-19 12:00:00');

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->withHeader('User-Agent', 'Firefox')
        ->postJson('/api/v1/visits')
        ->assertNoContent();

    expect(Redis::pfcount(['stats:visitors:2026-11-19']))->toBe(1)
        ->and((int) Redis::get('stats:views:2026-11-19'))->toBe(1)
        ->and(collect(Redis::keys('*'))->implode(' '))->not->toContain('203.0.113.7');
});

it('counts one visitor coming back as one visitor and two visits', function () {
    foreach (range(1, 2) as $visit) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->postJson('/api/v1/visits')->assertNoContent();
    }
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])->postJson('/api/v1/visits')->assertNoContent();

    $counts = app(VisitorCounter::class)->countsFor([app(VisitorCounter::class)->today()]);
    expect(array_values($counts)[0])->toBe(['visitors' => 2, 'views' => 3]);
});

it('counts the day by Baghdad time', function () {
    $this->travelTo('2026-11-19 22:30:00');

    $this->postJson('/api/v1/visits')->assertNoContent();

    expect((int) Redis::get('stats:views:2026-11-20'))->toBe(1);
});

it('limits one IP to 10 visits a minute', function () {
    foreach (range(1, 10) as $visit) {
        $this->postJson('/api/v1/visits')->assertNoContent();
    }

    $this->postJson('/api/v1/visits')->assertTooManyRequests();
});
