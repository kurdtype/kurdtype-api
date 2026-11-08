<?php

use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RequestOtpController;
use App\Http\Controllers\Api\V1\Auth\VerifyOtpController;
use App\Http\Controllers\Api\V1\LeaderboardController;
use App\Http\Controllers\Api\V1\MeAvatarController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MeSettingsController;
use App\Http\Controllers\Api\V1\MeStatsController;
use App\Http\Controllers\Api\V1\MeTestController;
use App\Http\Controllers\Api\V1\PingController;
use App\Http\Controllers\Api\V1\TestController;
use App\Http\Controllers\Api\V1\UserProfileController;
use App\Http\Controllers\Api\V1\WordController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('ping', PingController::class)->name('ping');
    Route::get('words', WordController::class)->name('words.index');
    Route::get('leaderboard', LeaderboardController::class)->name('leaderboard');
    Route::get('users/{username}', UserProfileController::class)->name('users.show');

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
        Route::post('me/avatar', [MeAvatarController::class, 'store'])
            ->middleware('throttle:avatar-upload')
            ->name('me.avatar.store');
        Route::delete('me/avatar', [MeAvatarController::class, 'destroy'])->name('me.avatar.destroy');
        Route::put('me/settings', MeSettingsController::class)->name('me.settings');
        Route::get('me/stats', MeStatsController::class)->name('me.stats');
        Route::get('me/tests', MeTestController::class)->name('me.tests');

        Route::post('tests', [TestController::class, 'store'])
            ->middleware('throttle:test-create')
            ->name('tests.store');
        Route::post('tests/{test}/start', [TestController::class, 'start'])
            ->middleware('throttle:test-start')
            ->can('start', 'test')
            ->name('tests.start');
        Route::post('tests/{test}/finish', [TestController::class, 'finish'])
            ->middleware('throttle:test-finish')
            ->name('tests.finish');
    });
});
