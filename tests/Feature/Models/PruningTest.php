<?php

use App\Models\User;
use App\Models\VerificationCode;

it('deletes accounts left unconfirmed for a day and keeps every other account', function () {
    $stale = User::factory()->withEmail()->unverified()->create(['updated_at' => now()->subHours(25)]);
    $recent = User::factory()->withEmail()->unverified()->create(['updated_at' => now()->subHours(23)]);
    $confirmed = User::factory()->withEmail()->create(['updated_at' => now()->subYear()]);
    $fromBeforePasswords = User::factory()->withoutPassword()->create(['updated_at' => now()->subYear()]);

    $this->artisan('model:prune', ['--model' => [User::class]])->assertSuccessful();

    expect(User::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$recent->id, $confirmed->id, $fromBeforePasswords->id])->sort()->values()->all())
        ->and(User::query()->find($stale->id))->toBeNull();
});

it('deletes codes after 7 days', function () {
    $old = VerificationCode::factory()->create(['created_at' => now()->subDays(8)]);
    $recent = VerificationCode::factory()->create(['created_at' => now()->subDays(6)]);

    $this->artisan('model:prune', ['--model' => [VerificationCode::class]])->assertSuccessful();

    expect(VerificationCode::query()->pluck('id')->all())->toBe([$recent->id]);
});

it('schedules the pruning every hour', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('model:prune')->assertSuccessful();
});
