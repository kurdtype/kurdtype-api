<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\VerifyOtpRequest;
use App\Http\Resources\OtpVerifiedResource;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class VerifyOtpController extends Controller
{
    /**
     * Trade a login code for a token, creating the account on first login.
     *
     * The status is set by hand because a resource answers 201 for a model
     * created in this request, and the contract says 200 either way.
     */
    public function __invoke(VerifyOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $phone = $request->validated('phone');

        if (! $otpService->verify($phone, $request->validated('code'))) {
            throw ValidationException::withMessages(['code' => __('otp.invalid')]);
        }

        $user = User::query()->createOrFirst(['phone' => $phone], ['phone_verified_at' => now()]);

        return OtpVerifiedResource::make($user, $user->createToken('web')->plainTextToken)
            ->response()
            ->setStatusCode(200);
    }
}
