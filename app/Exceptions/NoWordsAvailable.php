<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * The words table is empty, so no test can be served until it is seeded.
 */
class NoWordsAvailable extends RuntimeException
{
    /**
     * Answer 503 in the language of the request.
     */
    public function render(): JsonResponse
    {
        return response()->json(['message' => __('errors.no_words')], 503);
    }
}
