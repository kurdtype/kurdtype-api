<?php

use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Support\Facades\Hash;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function passwordReset(array $overrides = []): array
{
    return ['phone' => '9647501234567', 'code' => '123456', 'password' => 'newpass123', 'password_confirmation' => 'newpass123', ...$overrides];
}

it('sets a password for an account from before passwords and logs it in', function () {
    $user = User::factory()->withoutPassword()->create(['phone' => '9647501234567']);
    VerificationCode::factory()->reset()->create(['destination' => '9647501234567']);

    $response = $this->postJson('/api/v1/auth/password/reset', passwordReset());

    $response->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.has_password', true);
    expect(Hash::check('newpass123', $user->refresh()->password))->toBeTrue();
});

it('logs out every other device', function () {
    $user = User::factory()->create(['phone' => '9647501234567']);
    $oldToken = $user->createToken('web')->plainTextToken;
    VerificationCode::factory()->reset()->create(['destination' => '9647501234567']);

    $response = $this->postJson('/api/v1/auth/password/reset', passwordReset());

    $response->assertOk();
    expect($user->tokens()->count())->toBe(1);
    $this->app['auth']->forgetGuards();
    $this->withToken($oldToken)->getJson('/api/v1/me')->assertUnauthorized();
    $this->app['auth']->forgetGuards();
    $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk();
});

it('confirms the address of an unconfirmed account', function () {
    $user = User::factory()->withEmail('alwand@example.com')->unverified()->create();
    VerificationCode::factory()->email('alwand@example.com')->reset()->create();

    $this->postJson('/api/v1/auth/password/reset', passwordReset(['phone' => null, 'email' => 'alwand@example.com']))->assertOk();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

it('refuses a wrong code or a sign-up code and leaves the password alone', function (Closure $createCode, string $code) {
    $user = User::factory()->create(['phone' => '9647501234567']);
    $createCode();

    $this->postJson('/api/v1/auth/password/reset', passwordReset(['code' => $code]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);
    expect(Hash::check('password1', $user->refresh()->password))->toBeTrue();
})->with([
    'wrong code' => [fn () => VerificationCode::factory()->reset()->create(['destination' => '9647501234567']), '000000'],
    'sign-up code' => [fn () => VerificationCode::factory()->create(['destination' => '9647501234567']), '123456'],
    'expired code' => [fn () => VerificationCode::factory()->reset()->expired()->create(['destination' => '9647501234567']), '123456'],
]);

it('refuses a weak or unconfirmed new password', function (array $overrides) {
    VerificationCode::factory()->reset()->create(['destination' => '9647501234567']);
    User::factory()->create(['phone' => '9647501234567']);

    $this->postJson('/api/v1/auth/password/reset', passwordReset($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);
    expect(VerificationCode::query()->sole()->consumed_at)->toBeNull();
})->with([
    'too short' => [['password' => 'ab1', 'password_confirmation' => 'ab1']],
    'no number' => [['password' => 'onlyletters', 'password_confirmation' => 'onlyletters']],
    'not confirmed' => [['password_confirmation' => 'something1']],
]);
