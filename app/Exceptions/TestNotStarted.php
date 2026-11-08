<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Someone tried to finish a test whose clock never started.
 */
class TestNotStarted extends RuntimeException
{
    /**
     * Answer 409 in the language of the request.
     */
    public function render(): JsonResponse
    {
        return response()->json(['message' => __('errors.test_not_started')], 409);
    }
}
