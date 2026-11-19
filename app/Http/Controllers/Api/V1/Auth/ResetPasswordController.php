<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\CodePurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\LoggedInResource;
use App\Models\User;
use App\Services\VerificationCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResetPasswordController extends Controller
{
    /**
     * Set a new password with a reset code, and log in.
     *
     * The code proves the person owns the address, so the address counts as
     * confirmed. Every other device is logged out, in case the old password
     * was stolen.
     */
    public function __invoke(ResetPasswordRequest $request, VerificationCodeService $codes): JsonResponse
    {
        $channel = $request->channel();
        $address = $request->address();

        $user = $codes->check($address, CodePurpose::Reset, $request->validated('code'))
            ? User::findByAddress($address, $channel)
            : null;

        if ($user === null) {
            throw ValidationException::withMessages(['code' => __('auth.code_invalid')]);
        }

        DB::transaction(function () use ($user, $channel, $request): void {
            $user->password = $request->validated('password');
            $user->markAddressVerified($channel);
            $user->save();
            $user->tokens()->delete();
        });

        return LoggedInResource::issueFor($user);
    }
}
