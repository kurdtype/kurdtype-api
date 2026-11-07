<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Someone tried to start a test that waited too long for its first character.
 */
class TestExpired extends RuntimeException
{
    /**
     * Answer 410 in the language of the request.
     */
    public function render(): JsonResponse
    {
        return response()->json(['message' => __('errors.test_expired')], 410);
    }
}
