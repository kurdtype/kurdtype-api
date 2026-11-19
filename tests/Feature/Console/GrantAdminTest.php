<?php

use App\Models\User;

it('makes an account an admin by email, phone or username', function (string $login) {
    $user = User::factory()->withEmail('alwand@example.com')->create(['username' => 'ئالوەند']);
    User::factory()->create(['phone' => '9647501234567', 'username' => 'byphone']);

    $this->artisan('admin:grant', ['login' => $login])->assertSuccessful();

    expect(User::query()->where('is_admin', true)->count())->toBe(1);

    if ($login !== '9647501234567') {
        expect($user->refresh()->is_admin)->toBeTrue();
    }
})->with(['alwand@example.com', 'ALWAND@example.com', '9647501234567', 'ئالوەند']);

it('takes admin away with --revoke', function () {
    $user = User::factory()->admin()->create(['username' => 'boss']);

    $this->artisan('admin:grant', ['login' => 'boss', '--revoke' => true])
        ->expectsOutput('boss is no longer an admin.')
        ->assertSuccessful();

    expect($user->refresh()->is_admin)->toBeFalse();
});

it('refuses an unknown or unconfirmed account', function (Closure $setUp, string $login) {
    $setUp();

    $this->artisan('admin:grant', ['login' => $login])->assertFailed();

    expect(User::query()->where('is_admin', true)->count())->toBe(0);
})->with([
    'unknown' => [fn () => null, 'nobody'],
    'unconfirmed' => [fn () => User::factory()->withEmail('pending@example.com')->unverified()->create(), 'pending@example.com'],
]);
