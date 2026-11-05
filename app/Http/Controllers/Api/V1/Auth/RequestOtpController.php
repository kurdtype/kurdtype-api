<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RequestOtpRequest;
use App\Models\OtpCode;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;

class RequestOtpController extends Controller
{
    /**
     * Send a login code. The answer is the same whether or not the number has
     * an account, so this endpoint cannot be used to find out who has signed up.
     */
    public function __invoke(RequestOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $otpService->issue($request->validated('phone'), $request->ip());

        return response()->json([
            'message' => __('otp.sent'),
            'expires_in' => OtpCode::TTL_SECONDS,
            'resend_after' => OtpCode::RESEND_AFTER_SECONDS,
        ], 202);
    }
}
