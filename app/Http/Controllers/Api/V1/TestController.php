<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\FinishTestRequest;
use App\Http\Requests\StoreTestRequest;
use App\Http\Resources\NewTestResource;
use App\Http\Resources\ResultResource;
use App\Http\Resources\StartedTestResource;
use App\Models\Test;
use App\Services\TestFinisher;
use App\Services\TestStarter;
use App\Services\WordPicker;

class TestController extends Controller
{
    /**
     * Create a test. The words are stored so that finishing can compare the
     * typing against them, but the clock waits for the first typed character.
     */
    public function store(StoreTestRequest $request, WordPicker $wordPicker): NewTestResource
    {
        $duration = $request->integer('duration');

        $test = $request->user()->tests()->create([
            'duration_s' => $duration,
            'words' => $wordPicker->pick($duration * Test::WORDS_PER_SECOND),
            'status' => TestStatus::Ready,
        ]);

        return NewTestResource::make($test);
    }

    /**
     * Start the clock, on the server, at the first typed character.
     */
    public function start(Test $test, TestStarter $testStarter): StartedTestResource
    {
        return StartedTestResource::make($testStarter->start($test));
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
