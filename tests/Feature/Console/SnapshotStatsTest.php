<?php

use App\Models\DailyStat;
use App\Services\VisitorCounter;
use Illuminate\Support\Facades\Redis;

it('copies yesterday\'s counts into the database', function () {
    $this->travelTo('2026-11-18 12:00:00');
    $counter = app(VisitorCounter::class);
    $counter->record('203.0.113.1', 'Firefox');
    $counter->record('203.0.113.1', 'Firefox');
    $counter->record('203.0.113.2', 'Chrome');
    $this->travelTo('2026-11-19 00:10:00');

    $this->artisan('stats:snapshot')->assertSuccessful();

    $stat = DailyStat::query()->sole();
    expect($stat->date->format('Y-m-d'))->toBe('2026-11-18')
        ->and($stat->visitors)->toBe(2)
        ->and($stat->views)->toBe(3);
});

it('keeps the saved counts after Redis loses them', function () {
    $this->travelTo('2026-11-18 12:00:00');
    app(VisitorCounter::class)->record('203.0.113.1', 'Firefox');
    $this->artisan('stats:snapshot', ['--date' => '2026-11-18'])->assertSuccessful();
    Redis::flushdb();

    expect(app(VisitorCounter::class)->countsFor(['2026-11-18']))->toBe(['2026-11-18' => ['visitors' => 1, 'views' => 1]]);
});

it('refuses a badly written date', function () {
    $this->artisan('stats:snapshot', ['--date' => '19/11/2026'])->assertFailed();
});

it('runs every night', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('stats:snapshot')->assertSuccessful();
});
