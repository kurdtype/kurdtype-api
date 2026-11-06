<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Someone tried to finish a test that already has a result.
 */
class TestAlreadyFinished extends RuntimeException
{
    /**
     * Answer 409 in the language of the request.
     */
    public function render(): JsonResponse
    {
        return response()->json(['message' => __('errors.test_already_finished')], 409);
    }
}
