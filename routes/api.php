<?php

use App\Http\Controllers\Api\V1\Admin\AdminStatsController;
use App\Http\Controllers\Api\V1\Admin\AdminTestController;
use App\Http\Controllers\Api\V1\Admin\AdminUserController;
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutAllController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\ResendVerificationController;
use App\Http\Controllers\Api\V1\Auth\ResetPasswordController;
use App\Http\Controllers\Api\V1\Auth\VerifyController;
use App\Http\Controllers\Api\V1\LeaderboardController;
use App\Http\Controllers\Api\V1\MeAvatarController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MePasswordController;
use App\Http\Controllers\Api\V1\MeSettingsController;
use App\Http\Controllers\Api\V1\MeStatsController;
use App\Http\Controllers\Api\V1\MeTestController;
use App\Http\Controllers\Api\V1\PingController;
use App\Http\Controllers\Api\V1\TestController;
use App\Http\Controllers\Api\V1\UserProfileController;
use App\Http\Controllers\Api\V1\VisitController;
use App\Http\Controllers\Api\V1\WordController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('ping', PingController::class)->name('ping');
    Route::middleware('throttle:public')->group(function (): void {
        Route::get('words', WordController::class)->name('words.index');
        Route::get('leaderboard', LeaderboardController::class)->name('leaderboard');
        Route::get('users/{username}', UserProfileController::class)->name('users.show');
    });
    Route::post('visits', VisitController::class)->middleware('throttle:visits')->name('visits.store');

    Route::post('auth/register', RegisterController::class)
        ->middleware('throttle:code-send')
        ->name('auth.register');
    Route::post('auth/verify', VerifyController::class)
        ->middleware('throttle:code-check')
        ->name('auth.verify');
    Route::post('auth/verify/resend', ResendVerificationController::class)
        ->middleware('throttle:code-send')
        ->name('auth.verify.resend');
    Route::post('auth/login', LoginController::class)
        ->middleware('throttle:login')
        ->name('auth.login');
    Route::post('auth/password/forgot', ForgotPasswordController::class)
        ->middleware('throttle:code-send')
        ->name('auth.password.forgot');
    Route::post('auth/password/reset', ResetPasswordController::class)
        ->middleware('throttle:code-check')
        ->name('auth.password.reset');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/logout', LogoutController::class)->name('auth.logout');
        Route::post('auth/logout-all', LogoutAllController::class)->name('auth.logout-all');
        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::patch('me', [MeController::class, 'update'])->name('me.update');
        Route::put('me/password', MePasswordController::class)
            ->middleware('throttle:password-change')
            ->name('me.password');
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

        Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function (): void {
            Route::get('stats', AdminStatsController::class)->name('stats');
            Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
            Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
            Route::get('tests/suspicious', [AdminTestController::class, 'suspicious'])->name('tests.suspicious');
            Route::delete('tests/{test}', [AdminTestController::class, 'destroy'])->name('tests.destroy');
        });
    });
});
