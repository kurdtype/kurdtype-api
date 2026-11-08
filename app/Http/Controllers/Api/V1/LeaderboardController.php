<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\LeaderboardPeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListLeaderboardRequest;
use App\Http\Resources\LeaderboardEntryResource;
use App\Services\LeaderboardService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeaderboardController extends Controller
{
    /**
     * Show the top of a board. The route is public, so the token is read here
     * instead of in `auth:sanctum`, and a bad token simply counts as a guest.
     */
    public function __invoke(ListLeaderboardRequest $request, LeaderboardService $leaderboard): AnonymousResourceCollection
    {
        $duration = $request->integer('duration');
        $period = $request->enum('period', LeaderboardPeriod::class);
        $user = $request->user('sanctum');
        $myEntry = $user === null ? null : $leaderboard->entryFor($user, $duration, $period);

        return LeaderboardEntryResource::collection($leaderboard->top($duration, $period))
            ->additional(['me' => $myEntry === null ? null : LeaderboardEntryResource::make($myEntry)->resolve($request)]);
    }
}
