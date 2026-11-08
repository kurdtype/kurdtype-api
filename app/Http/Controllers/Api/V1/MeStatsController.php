<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StatsResource;
use Illuminate\Http\Request;

class MeStatsController extends Controller
{
    /**
     * Show the user's totals and personal bests.
     */
    public function __invoke(Request $request): StatsResource
    {
        return StatsResource::make($request->user());
    }
}
