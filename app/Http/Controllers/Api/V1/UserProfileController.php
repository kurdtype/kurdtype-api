<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicProfileResource;
use App\Models\User;

class UserProfileController extends Controller
{
    /**
     * Show a public profile. Names are stored normalised, so the link is too.
     */
    public function __invoke(string $username): PublicProfileResource
    {
        return PublicProfileResource::make(
            User::query()->where('username', User::normalizeUsername($username))->firstOrFail(),
        );
    }
}
