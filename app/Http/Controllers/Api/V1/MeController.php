<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateMeRequest;
use App\Http\Resources\UserResource;
use App\Services\LeaderboardService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MeController extends Controller
{
    /**
     * Show the logged-in user with their settings.
     */
    public function show(Request $request): UserResource
    {
        return UserResource::make($request->user());
    }

    /**
     * Set or change the username.
     *
     * Two people can pass the unique rule at the same moment, so the database
     * index has the last word and losing that race is a normal 422.
     *
     * A first username puts the scores earned so far on the leaderboard.
     */
    public function update(UpdateMeRequest $request, LeaderboardService $leaderboard): UserResource
    {
        $user = $request->user();
        $hadNoUsername = $user->username === null;

        try {
            $user->update($request->validated());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'username' => __('validation.unique', ['attribute' => __('validation.attributes.username')]),
            ]);
        }

        if ($hadNoUsername) {
            rescue(fn () => $leaderboard->addExistingScores($user));
        }

        return UserResource::make($user);
    }
}
