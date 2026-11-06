<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\FinishTestRequest;
use App\Http\Requests\StartTestRequest;
use App\Http\Resources\ResultResource;
use App\Http\Resources\StartedTestResource;
use App\Models\Test;
use App\Services\TestFinisher;
use App\Services\WordPicker;

class TestController extends Controller
{
    /**
     * Start a test. The clock starts here, on the server, and the words are
     * stored so that finishing can compare the typing against them.
     */
    public function store(StartTestRequest $request, WordPicker $wordPicker): StartedTestResource
    {
        $duration = $request->integer('duration');

        $test = $request->user()->tests()->create([
            'duration_s' => $duration,
            'words' => $wordPicker->pick($duration * Test::WORDS_PER_SECOND),
            'status' => TestStatus::Started,
            'started_at' => now(),
        ]);

        return StartedTestResource::make($test);
    }

    /**
     * Finish a test. Only the keystrokes are read from the request, so any
     * score the browser sends is ignored.
     */
    public function finish(FinishTestRequest $request, Test $test, TestFinisher $testFinisher): ResultResource
    {
        return ResultResource::make($testFinisher->finish($test, $request->validated('keystrokes')));
    }
}
