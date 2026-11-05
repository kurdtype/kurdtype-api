<?php

use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RequestOtpController;
use App\Http\Controllers\Api\V1\Auth\VerifyOtpController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PingController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('ping', PingController::class)->name('ping');

    Route::post('auth/otp/request', RequestOtpController::class)
        ->middleware('throttle:otp-request')
        ->name('auth.otp.request');
    Route::post('auth/otp/verify', VerifyOtpController::class)
        ->middleware('throttle:otp-verify')
        ->name('auth.otp.verify');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/logout', LogoutController::class)->name('auth.logout');
        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::patch('me', [MeController::class, 'update'])->name('me.update');
    });
});
