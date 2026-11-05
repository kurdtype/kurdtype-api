<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateMeRequest;
use App\Http\Resources\UserResource;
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
     */
    public function update(UpdateMeRequest $request): UserResource
    {
        $user = $request->user();

        try {
            $user->update($request->validated());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'username' => __('validation.unique', ['attribute' => __('validation.attributes.username')]),
            ]);
        }

        return UserResource::make($user);
    }
}
