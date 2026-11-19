<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\CodePurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SendCodeRequest;
use App\Http\Resources\CodeSentResource;
use App\Models\User;
use App\Services\VerificationCodeService;
use Illuminate\Http\JsonResponse;

class ResendVerificationController extends Controller
{
    /**
     * Send a new sign-up code. The answer is the same whether or not the
     * address has an unconfirmed account, so it cannot be used to find out
     * who has signed up.
     */
    public function __invoke(SendCodeRequest $request, VerificationCodeService $codes): JsonResponse
    {
        $channel = $request->channel();
        $user = User::findByAddress($request->address(), $channel);

        if ($user !== null && ! $user->isVerified()) {
            $codes->send($request->address(), $channel, CodePurpose::Verify, $request->ip());
        }

        return CodeSentResource::make($channel)->response()->setStatusCode(202);
    }
}
