<?php

use App\Models\Test;

it('deletes abandoned tests and clears old keystroke logs but keeps every score', function () {
    $this->travelTo('2026-11-19 12:00:00');
    $keystrokes = [['k' => 'ک', 't' => 0]];
    $oldReady = Test::factory()->ready()->create(['created_at' => now()->subMinutes(61)]);
    $newReady = Test::factory()->ready()->create(['created_at' => now()->subMinutes(59)]);
    $oldStarted = Test::factory()->create(['created_at' => now()->subHours(2)]);
    $oldRejected = Test::factory()->rejected()->create(['finished_at' => now()->subDays(8), 'keystrokes' => $keystrokes]);
    $newRejected = Test::factory()->rejected()->create(['finished_at' => now()->subDays(6), 'keystrokes' => $keystrokes]);
    $oldCompleted = Test::factory()->completed(88.0)->create(['finished_at' => now()->subDays(91), 'keystrokes' => $keystrokes]);
    $newCompleted = Test::factory()->completed()->create(['finished_at' => now()->subDays(89), 'keystrokes' => $keystrokes]);

    $this->artisan('tests:prune')
        ->expectsOutput('Deleted 2 abandoned tests, and cleared the keystrokes of 1 rejected and 1 completed tests.')
        ->assertSuccessful();

    expect(Test::query()->find($oldReady->id))->toBeNull()
        ->and(Test::query()->find($oldStarted->id))->toBeNull()
        ->and(Test::query()->find($newReady->id))->not->toBeNull()
        ->and($oldRejected->refresh()->keystrokes)->toBeNull()
        ->and($newRejected->refresh()->keystrokes)->toBe($keystrokes)
        ->and($oldCompleted->refresh()->keystrokes)->toBeNull()
        ->and($oldCompleted->wpm)->toBe(88.0)
        ->and($newCompleted->refresh()->keystrokes)->toBe($keystrokes);
});

it('runs every hour', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('tests:prune')->assertSuccessful();
});
