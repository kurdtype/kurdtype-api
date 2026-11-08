<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadAvatarRequest;
use App\Http\Resources\UserResource;
use App\Services\AvatarService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MeAvatarController extends Controller
{
    /**
     * Upload or replace the profile picture.
     */
    public function store(UploadAvatarRequest $request, AvatarService $avatars): UserResource
    {
        $avatars->replace($request->user(), $request->file('avatar'));

        return UserResource::make($request->user());
    }

    /**
     * Remove the profile picture.
     */
    public function destroy(Request $request, AvatarService $avatars): Response
    {
        $avatars->remove($request->user());

        return response()->noContent();
    }
}
