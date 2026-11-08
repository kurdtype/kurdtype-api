<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListMyTestsRequest;
use App\Http\Resources\ResultCollection;
use App\Models\Test;

class MeTestController extends Controller
{
    /**
     * How many tests one page holds.
     */
    private const int PER_PAGE = 20;

    /**
     * List the user's completed tests, newest first. Tests from the same
     * moment fall back to their id, so a test cannot show on two pages.
     */
    public function __invoke(ListMyTestsRequest $request): ResultCollection
    {
        $user = $request->user();

        $tests = $user->tests()
            ->completed()
            ->when($request->validated('duration'), fn ($query, $duration) => $query->where('duration_s', $duration))
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, Test::RESULT_COLUMNS);

        $personalBestIds = $user->personalBests()->pluck('id');

        $tests->each(function (Test $test) use ($personalBestIds): void {
            $test->isPersonalBest = $personalBestIds->contains($test->id);
        });

        return ResultCollection::make($tests);
    }
}
