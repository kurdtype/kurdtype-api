<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\CodeChannel;
use App\Enums\CodePurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\CodeSentResource;
use App\Models\User;
use App\Services\VerificationCodeService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;

class RegisterController extends Controller
{
    /**
     * Create an unconfirmed account and send it a code.
     *
     * An unconfirmed account already holding the address is taken over: it
     * gets the new username and password, and the old code stops working.
     * Two sign-ups can pass validation at the same moment, so the database
     * indexes have the last word and losing that race is a normal 422.
     */
    public function __invoke(RegisterRequest $request, VerificationCodeService $codes): JsonResponse
    {
        $channel = $request->channel();
        $address = $request->address();

        $user = $request->pendingAccount() ?? new User([
            $channel === CodeChannel::Email ? 'email' : 'phone' => $address,
            'settings' => [...(new User)->settings, 'language' => App::getLocale()],
        ]);

        $user->fill([
            'username' => $request->validated('username'),
            'password' => $request->validated('password'),
        ]);

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            $field = User::query()->where('username', $user->username)->exists() ? 'username' : ($channel === CodeChannel::Email ? 'email' : 'phone');

            throw ValidationException::withMessages([
                $field => $field === 'username'
                    ? __('validation.unique', ['attribute' => __('validation.attributes.username')])
                    : __("validation.custom.{$field}.unique"),
            ]);
        }

        $codes->send($address, $channel, CodePurpose::Verify, $request->ip());

        return CodeSentResource::make($channel)->response()->setStatusCode(202);
    }
}
