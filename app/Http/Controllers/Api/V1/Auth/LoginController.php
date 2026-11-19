<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\LoggedInResource;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\VerificationCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /**
     * A hash checked when there is no account or no password, so a missing
     * account takes as long to refuse as a wrong password.
     */
    private const string DUMMY_HASH = '$2y$12$DM1SBxJDTH/Hy9EFPQSsR.e7zl50RDZY/79wjyWf/r060fVTvqKd2';

    /**
     * Log in with an email, phone or username and the password.
     *
     * A wrong login and a wrong password get the same answer. Only someone
     * with the right password learns that an account is unconfirmed, and a
     * new code is sent so they can finish signing up.
     */
    public function __invoke(LoginRequest $request, VerificationCodeService $codes): JsonResponse
    {
        $password = $request->validated('password');
        $user = $this->findUser(trim($request->validated('login')));

        if ($user === null || ! $user->hasPassword()) {
            Hash::check($password, self::DUMMY_HASH);

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        if (! $user->isVerified()) {
            $codes->send($user->codeAddress(), $user->codeChannel(), CodePurpose::Verify, $request->ip());

            return response()->json([
                'message' => __('auth.needs_verification'),
                'needs_verification' => true,
                'channel' => $user->codeChannel()->value,
                'expires_in' => VerificationCode::TTL_SECONDS,
                'resend_after' => VerificationCode::RESEND_AFTER_SECONDS,
                'email' => $user->email,
                'phone' => $user->phone,
            ], 403);
        }

        return LoggedInResource::issueFor($user);
    }

    /**
     * Find the account a login names: an email, a phone or a username.
     *
     * New usernames need a letter, but a name from before that rule can be
     * all digits, so a phone-shaped login with no phone account is tried as a
     * username too.
     */
    private function findUser(string $login): ?User
    {
        if (str_contains($login, '@')) {
            return User::findByAddress(mb_strtolower($login), CodeChannel::Email);
        }

        if (preg_match(VerificationCode::PHONE_PATTERN, $login) === 1) {
            return User::findByAddress($login, CodeChannel::Whatsapp)
                ?? User::query()->where('username', $login)->first();
        }

        return User::query()->where('username', User::normalizeUsername($login))->first();
    }
}
