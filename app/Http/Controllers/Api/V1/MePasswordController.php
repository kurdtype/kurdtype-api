<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePasswordRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MePasswordController extends Controller
{
    /**
     * Change the password, and log out every other device. The token this
     * request used keeps working.
     */
    public function __invoke(UpdatePasswordRequest $request): Response
    {
        $user = $request->user();

        DB::transaction(function () use ($user, $request): void {
            $user->update(['password' => $request->validated('password')]);
            $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        });

        return response()->noContent();
    }
}
