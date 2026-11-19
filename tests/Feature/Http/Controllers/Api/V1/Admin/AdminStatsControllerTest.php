<?php

use App\Models\DailyStat;
use App\Models\Test;
use App\Models\User;
use App\Services\VisitorCounter;
use Laravel\Sanctum\Sanctum;

it('gives the totals and one row per day, oldest first', function () {
    $this->travelTo('2026-11-19 12:00:00');
    $admin = User::factory()->admin()->create(['phone_verified_at' => '2026-11-01 10:00:00']);
    Sanctum::actingAs($admin);
    User::factory()->create(['phone_verified_at' => '2026-11-19 09:00:00']);
    User::factory()->create(['phone_verified_at' => '2026-11-18 22:00:00']);
    User::factory()->withEmail()->unverified()->create();
    Test::factory()->for($admin)->completed()->create(['finished_at' => '2026-11-19 08:00:00']);
    Test::factory()->for($admin)->completed()->create(['finished_at' => '2026-11-17 08:00:00']);
    Test::factory()->for($admin)->rejected()->create(['finished_at' => '2026-11-19 08:00:00']);
    DailyStat::query()->create(['date' => '2026-11-18', 'visitors' => 40, 'views' => 55]);
    $counter = app(VisitorCounter::class);
    $counter->record('203.0.113.1', 'Firefox');
    $counter->record('203.0.113.1', 'Firefox');
    $counter->record('203.0.113.2', 'Chrome');

    $response = $this->getJson('/api/v1/admin/stats?days=3');

    $response->assertOk()->assertExactJson(['data' => [
        'totals' => [
            'users' => 4,
            'verified_users' => 3,
            'tests_completed' => 2,
            'visitors_today' => 2,
            'visitors_7_days' => 2,
            'visitors_30_days' => 2,
            'views_today' => 3,
        ],
        'daily' => [
            ['date' => '2026-11-17', 'visitors' => 0, 'views' => 0, 'signups' => 0, 'tests_completed' => 1],
            ['date' => '2026-11-18', 'visitors' => 40, 'views' => 55, 'signups' => 0, 'tests_completed' => 0],
            ['date' => '2026-11-19', 'visitors' => 2, 'views' => 3, 'signups' => 2, 'tests_completed' => 1],
        ],
    ]]);
});

it('counts someone who came on several days once over 7 days', function () {
    $this->travelTo('2026-11-17 12:00:00');
    app(VisitorCounter::class)->record('203.0.113.1', 'Firefox');
    $this->travelTo('2026-11-19 12:00:00');
    app(VisitorCounter::class)->record('203.0.113.1', 'Firefox');
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->getJson('/api/v1/admin/stats')
        ->assertOk()
        ->assertJsonPath('data.totals.visitors_7_days', 1)
        ->assertJsonCount(30, 'data.daily');
});

it('refuses anyone who is not an admin', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/admin/stats')
        ->assertForbidden()
        ->assertExactJson(['message' => 'You are not allowed to do this.']);
});

it('refuses without a token', function () {
    $this->getJson('/api/v1/admin/stats')->assertUnauthorized();
});

it('refuses a bad number of days', function (mixed $days) {
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->getJson('/api/v1/admin/stats?days='.$days)->assertUnprocessable()->assertJsonValidationErrors(['days']);
})->with([0, 366, 'week']);
