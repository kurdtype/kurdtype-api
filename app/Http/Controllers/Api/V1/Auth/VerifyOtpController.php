<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class VerifyOtpController extends Controller
{
    /**
     * Trade a login code for a token, creating the account on first login.
     */
    public function __invoke(VerifyOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $phone = $request->validated('phone');

        if (! $otpService->verify($phone, $request->validated('code'))) {
            throw ValidationException::withMessages(['code' => __('otp.invalid')]);
        }

        $user = User::query()->createOrFirst(['phone' => $phone], ['phone_verified_at' => now()]);

        return response()->json([
            'token' => $user->createToken('web')->plainTextToken,
            'user' => UserResource::make($user),
            'is_new' => $user->wasRecentlyCreated,
        ]);
    }
}
