<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\CodePurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerifyRequest;
use App\Http\Resources\LoggedInResource;
use App\Models\User;
use App\Services\VerificationCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class VerifyController extends Controller
{
    /**
     * Confirm a new account's address with its code, and log it in.
     */
    public function __invoke(VerifyRequest $request, VerificationCodeService $codes): JsonResponse
    {
        $channel = $request->channel();
        $address = $request->address();

        $user = $codes->check($address, CodePurpose::Verify, $request->validated('code'))
            ? User::findByAddress($address, $channel)
            : null;

        if ($user === null) {
            throw ValidationException::withMessages(['code' => __('auth.code_invalid')]);
        }

        $user->markAddressVerified($channel);
        $user->save();

        return LoggedInResource::issueFor($user);
    }
}
