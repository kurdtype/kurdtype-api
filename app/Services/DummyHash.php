<?php

namespace App\Services;

use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * Runs a password check that can never pass, so that refusing a missing code
 * or an unknown account takes as long as refusing a wrong one, and the timing
 * gives nothing away.
 *
 * The hash is made once per process with the app's own settings, so it costs
 * exactly what a real check costs: the production cost on the server, and a
 * cheap one in tests.
 */
class DummyHash
{
    private static ?string $hash = null;

    /**
     * Spend the time of one real password check.
     */
    public static function check(#[SensitiveParameter] string $value): void
    {
        Hash::check($value, self::$hash ??= Hash::make('dummy-value-that-is-never-anyones-password'));
    }
}
