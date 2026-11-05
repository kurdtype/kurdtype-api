<?php

namespace App\Providers;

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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * Define the rate limiters for the login endpoints.
     *
     * Limiters run before validation, so `phone` can still be anything here.
     * The IP limit is loose because Iraqi mobile networks share IP addresses.
     * Verify is limited on phone and IP together, because a limit on the phone
     * alone would let a stranger lock its owner out of logging in.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('otp-request', function (Request $request): array {
            $phone = $request->input('phone');
            $limits = [Limit::perHour(60)->by('ip:'.$request->ip())];

            if (is_string($phone)) {
                $limits[] = Limit::perMinute(3)->by('phone-minute:'.$phone);
                $limits[] = Limit::perHour(10)->by('phone-hour:'.$phone);
            }

            return $limits;
        });

        RateLimiter::for('otp-verify', function (Request $request): Limit {
            $phone = $request->input('phone');

            return Limit::perMinute(10)->by((is_string($phone) ? $phone : '').'|'.$request->ip());
        });
    }
}
