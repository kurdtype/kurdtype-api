<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;

it('deletes the token used for the request and leaves other tokens alone', function () {
    $user = User::factory()->create();
    $currentToken = $user->createToken('web')->plainTextToken;
    $otherToken = $user->createToken('other')->plainTextToken;

    $response = $this->withToken($currentToken)->postJson('/api/v1/auth/logout');

    $response->assertNoContent();
    expect($user->tokens()->pluck('name')->all())->toBe(['other']);

    Auth::forgetGuards();
    $this->withToken($currentToken)->getJson('/api/v1/me')->assertUnauthorized();

    Auth::forgetGuards();
    $this->withToken($otherToken)->getJson('/api/v1/me')->assertOk();
});

it('refuses a request without a token', function () {
    $response = $this->postJson('/api/v1/auth/logout');

    $response->assertUnauthorized();
});
