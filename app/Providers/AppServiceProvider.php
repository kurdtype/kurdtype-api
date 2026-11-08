<?php

namespace App\Providers;

use App\Models\OtpCode;
use App\Services\LogOtpSender;
use App\Services\OtpiqOtpSender;
use App\Services\OtpSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(OtpSender::class, fn (): OtpSender => $this->app->isLocal()
            ? new LogOtpSender
            : new OtpiqOtpSender);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * Define the rate limiters.
     *
     * Limiters run before validation, so `phone` can still be anything here,
     * and a bad number must get its 422 however often it is sent. The IP limit
     * on sending is not here for the same reason: only a request that sends a
     * code may count towards it, so RequestOtpController applies it.
     * Verify is limited on phone and IP together, because a limit on the phone
     * alone would let a stranger lock its owner out of logging in.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('otp-request', function (Request $request): Limit|array {
            $phone = $request->input('phone');

            if (! is_string($phone) || preg_match(OtpCode::PHONE_PATTERN, $phone) !== 1) {
                return Limit::none();
            }

            return [
                Limit::perMinute(3)->by('phone-minute:'.$phone),
                Limit::perHour(10)->by('phone-hour:'.$phone),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request): Limit {
            $phone = $request->input('phone');

            return Limit::perMinute(10)->by((is_string($phone) ? $phone : '').'|'.$request->ip());
        });

        RateLimiter::for('avatar-upload', fn (Request $request): Limit => Limit::perMinute(5)->by($request->user()->id));

        RateLimiter::for('test-create', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()->id));

        RateLimiter::for('test-start', fn (Request $request): Limit => Limit::perMinute(30)->by($request->user()->id));

        RateLimiter::for('test-finish', fn (Request $request): Limit => Limit::perMinute(30)->by($request->user()->id));
    }
}
