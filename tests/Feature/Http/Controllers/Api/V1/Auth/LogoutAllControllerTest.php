<?php

use App\Models\User;

it('logs out every device', function () {
    $user = User::factory()->create();
    $firstToken = $user->createToken('web')->plainTextToken;
    $secondToken = $user->createToken('web')->plainTextToken;
    $someoneElse = User::factory()->create();
    $someoneElse->createToken('web');

    $this->withToken($firstToken)->postJson('/api/v1/auth/logout-all')->assertNoContent();

    expect($user->tokens()->count())->toBe(0)
        ->and($someoneElse->tokens()->count())->toBe(1);
    $this->app['auth']->forgetGuards();
    $this->withToken($secondToken)->getJson('/api/v1/me')->assertUnauthorized();
});

it('refuses without a token', function () {
    $this->postJson('/api/v1/auth/logout-all')->assertUnauthorized();
});
