<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RequestOtpRequest;
use App\Http\Resources\OtpSentResource;
use App\Models\OtpCode;
use App\Services\OtpService;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

class RequestOtpController extends Controller
{
    /**
     * Send a login code. The answer is the same whether or not the number has
     * an account, so this endpoint cannot be used to find out who has signed up.
     *
     * Mobile networks put many people behind one IP, so the IP limit counts
     * codes actually sent. It lives here because the valid number and the phone
     * limits have both been checked by this point, which keeps junk requests
     * from using up the allowance of everyone sharing the address.
     */
    public function __invoke(RequestOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $ip = $request->ip();
        $ipLimitKey = 'otp-sends-per-ip:'.$ip;

        $wasSent = RateLimiter::attempt(
            $ipLimitKey,
            OtpCode::MAX_SENDS_PER_IP_PER_HOUR,
            fn () => $otpService->issue($request->validated('phone'), $ip),
            3600,
        );

        if ($wasSent === false) {
            throw new ThrottleRequestsException(headers: [
                'Retry-After' => RateLimiter::availableIn($ipLimitKey),
            ]);
        }

        return OtpSentResource::make(null)->response()->setStatusCode(202);
    }
}
