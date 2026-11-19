<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListUsersRequest;
use App\Http\Resources\AdminUserCollection;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\AvatarService;
use App\Services\LeaderboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AdminUserController extends Controller
{
    /**
     * How many accounts one page holds.
     */
    private const int PER_PAGE = 25;

    /**
     * List accounts, newest first, optionally searching usernames, emails and
     * phone numbers.
     */
    public function index(ListUsersRequest $request): AdminUserCollection
    {
        $search = $request->validated('search');

        $users = User::query()
            ->when(is_string($search) && $search !== '', function ($query) use ($search): void {
                $pattern = '%'.addcslashes($search, '\\%_').'%';

                $query->where(fn ($query) => $query
                    ->where('username', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern)
                    ->orWhere('phone', 'like', $pattern));
            })
            ->withCount(['tests as tests_completed' => fn ($query) => $query->completed()])
            ->withMax(['tests as best_wpm' => fn ($query) => $query->completed()], 'wpm')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return AdminUserCollection::make($users);
    }

    /**
     * Delete an account and everything it owns, and take it off the boards.
     *
     * Its tests go with it through the foreign key. Admins cannot be deleted,
     * which also stops an admin deleting themselves.
     */
    public function destroy(User $user, AvatarService $avatars, LeaderboardService $leaderboard): Response|JsonResponse
    {
        if ($user->is_admin) {
            return response()->json(['message' => __('errors.cannot_delete_admin')], 422);
        }

        if ($user->avatar_path !== null) {
            $avatars->remove($user);
        }

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            VerificationCode::query()->whereIn('destination', array_filter([$user->email, $user->phone]))->delete();
            $user->delete();
        });

        $leaderboard->forget($user->id);

        return response()->noContent();
    }
}
