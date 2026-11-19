<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('changes the password and logs out only the other devices', function () {
    $user = User::factory()->create();
    $thisDevice = $user->createToken('web')->plainTextToken;
    $otherDevice = $user->createToken('web')->plainTextToken;

    $this->withToken($thisDevice)->putJson('/api/v1/me/password', [
        'current_password' => 'password1',
        'password' => 'newpass123',
        'password_confirmation' => 'newpass123',
    ])->assertNoContent();

    expect(Hash::check('newpass123', $user->refresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(1);
    $this->app['auth']->forgetGuards();
    $this->withToken($thisDevice)->getJson('/api/v1/me')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($otherDevice)->getJson('/api/v1/me')->assertUnauthorized();
});

it('lets an account from before passwords set one without a current password', function () {
    $user = User::factory()->withoutPassword()->create();

    $this->withToken($user->createToken('web')->plainTextToken)->putJson('/api/v1/me/password', [
        'password' => 'newpass123',
        'password_confirmation' => 'newpass123',
    ])->assertNoContent();

    expect(Hash::check('newpass123', $user->refresh()->password))->toBeTrue();
});

it('refuses a wrong or missing current password', function (array $payload, string $expectedMessage) {
    $user = User::factory()->create();

    $response = $this->withHeader('Accept-Language', 'en')
        ->withToken($user->createToken('web')->plainTextToken)
        ->putJson('/api/v1/me/password', [...$payload, 'password' => 'newpass123', 'password_confirmation' => 'newpass123']);

    $response->assertUnprocessable()->assertJsonPath('errors.current_password', [$expectedMessage]);
    expect(Hash::check('password1', $user->refresh()->password))->toBeTrue();
})->with([
    'wrong' => [['current_password' => 'wrong-password1'], 'The current password is wrong.'],
    'missing' => [[], 'The current password field is required.'],
]);

it('refuses a weak new password', function () {
    $user = User::factory()->create();

    $this->withToken($user->createToken('web')->plainTextToken)->putJson('/api/v1/me/password', [
        'current_password' => 'password1',
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
});

it('limits password changes to 5 a minute', function () {
    $token = User::factory()->create()->createToken('web')->plainTextToken;

    foreach (range(1, 5) as $try) {
        $this->withToken($token)->putJson('/api/v1/me/password', ['current_password' => 'wrong-password1', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertUnprocessable();
    }

    $this->withToken($token)->putJson('/api/v1/me/password', ['current_password' => 'password1', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
        ->assertTooManyRequests();
});

it('refuses without a token', function () {
    $this->putJson('/api/v1/me/password', [])->assertUnauthorized();
});
