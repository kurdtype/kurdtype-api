<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\CodePurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SendCodeRequest;
use App\Http\Resources\CodeSentResource;
use App\Models\User;
use App\Services\VerificationCodeService;
use Illuminate\Http\JsonResponse;

class ForgotPasswordController extends Controller
{
    /**
     * Send a password reset code. The answer is the same whether or not the
     * address has an account, so it cannot be used to find out who has
     * signed up.
     */
    public function __invoke(SendCodeRequest $request, VerificationCodeService $codes): JsonResponse
    {
        $channel = $request->channel();

        if (User::findByAddress($request->address(), $channel) !== null) {
            $codes->send($request->address(), $channel, CodePurpose::Reset, $request->ip());
        }

        return CodeSentResource::make($channel)->response()->setStatusCode(202);
    }
}
