<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListWordsRequest;
use App\Http\Resources\WordListResource;
use App\Services\WordPicker;

class WordController extends Controller
{
    /**
     * How many words to send when the request does not say.
     */
    private const int DEFAULT_COUNT = 100;

    /**
     * Give guests random words. They type locally, so nothing comes back.
     */
    public function __invoke(ListWordsRequest $request, WordPicker $wordPicker): WordListResource
    {
        return WordListResource::make($wordPicker->pick($request->integer('count', self::DEFAULT_COUNT)));
    }
}
