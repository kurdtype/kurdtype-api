<?php

namespace App\Providers;

use App\Models\User;
use App\Models\VerificationCode;
use App\Services\LogOtpSender;
use App\Services\OtpiqOtpSender;
use App\Services\OtpSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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

        Gate::define('admin', fn (User $user): bool => $user->is_admin);

        Password::defaults(fn (): Password => $this->app->isProduction()
            ? Password::min(8)->letters()->numbers()->uncompromised()
            : Password::min(8)->letters()->numbers());
    }

    /**
     * Define the rate limiters.
     *
     * Limiters run before validation, so the email or phone can still be
     * anything here, and a bad one must get its 422 however often it is sent.
     * The per-IP and whole-site limits on sending are in
     * VerificationCodeService, because only a request that really sends a code
     * may count towards them.
     *
     * The per-minute limits are keyed on the address and the IP together, so
     * a stranger cannot use up an owner's allowance from another network.
     *
     * Limits on an IP alone are generous, because Iraqi mobile networks and
     * school labs put many people behind one shared address. The tight limits
     * are the ones on an account, an address or a login.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('code-send', function (Request $request): Limit|array {
            $address = $this->codeAddress($request);

            if ($address === null) {
                return Limit::none();
            }

            return [
                Limit::perMinute(3)->by('code-send-minute:'.$address.'|'.$request->ip()),
                Limit::perHour(10)->by('code-send-hour:'.$address),
                Limit::perDay(10)->by('code-send-day:'.$address),
            ];
        });

        RateLimiter::for('code-check', fn (Request $request): Limit => Limit::perMinute(10)
            ->by('code-check:'.($this->codeAddress($request) ?? '').'|'.$request->ip()));

        RateLimiter::for('login', function (Request $request): array {
            $login = $request->input('login');

            return [
                Limit::perMinute(5)->by('login:'.(is_string($login) ? mb_strtolower(trim($login)) : '').'|'.$request->ip()),
                Limit::perMinute(100)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('visits', fn (Request $request): Limit => Limit::perMinute(60)->by('visits:'.$request->ip()));

        RateLimiter::for('password-change', fn (Request $request): Limit => Limit::perMinute(5)->by($request->user()->id));

        RateLimiter::for('avatar-upload', fn (Request $request): Limit => Limit::perMinute(5)->by($request->user()->id));

        RateLimiter::for('test-create', fn (Request $request): array => [
            Limit::perMinute(20)->by('test-create-minute:'.$request->user()->id),
            Limit::perDay(500)->by('test-create-day:'.$request->user()->id),
        ]);

        RateLimiter::for('test-start', fn (Request $request): Limit => Limit::perMinute(30)->by($request->user()->id));

        RateLimiter::for('test-finish', fn (Request $request): Limit => Limit::perMinute(10)->by($request->user()->id));

        RateLimiter::for('public', fn (Request $request): Limit => Limit::perMinute(600)->by('public:'.$request->ip()));
    }

    /**
     * The well-formed email or phone a code request names, or null.
     */
    private function codeAddress(Request $request): ?string
    {
        $email = $request->input('email');
        $phone = $request->input('phone');

        if (is_string($email) && str_contains($email, '@')) {
            return mb_strtolower(trim($email));
        }

        if (is_string($phone) && preg_match(VerificationCode::PHONE_PATTERN, $phone) === 1) {
            return $phone;
        }

        return null;
    }
}
