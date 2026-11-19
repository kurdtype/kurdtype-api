<?php

use App\Models\Word;

it('limits one IP to 600 requests a minute across the public pages', function () {
    Word::factory()->create();

    foreach (range(1, 200) as $round) {
        $this->getJson('/api/v1/words?count=10')->assertOk();
        $this->getJson('/api/v1/leaderboard?duration=15&period=all')->assertOk();
        $this->getJson('/api/v1/users/nobody')->assertNotFound();
    }

    $this->getJson('/api/v1/leaderboard?duration=15&period=all')->assertTooManyRequests()->assertHeader('Retry-After');
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->getJson('/api/v1/words?count=10')->assertOk();
});
