<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * The Redis database phpunit.xml gives the tests. Dev data lives in 0.
     */
    private const string REDIS_DATABASE = '15';

    /**
     * Stop any test from reaching a real outside service, and give each test
     * an empty Redis database of its own.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        if ((string) config('database.redis.default.database') !== self::REDIS_DATABASE) {
            throw new RuntimeException('Refusing to run: the tests would wipe a Redis database that is not theirs.');
        }

        Redis::flushdb();
        $this->beforeApplicationDestroyed(fn () => Redis::flushdb());
    }
}
