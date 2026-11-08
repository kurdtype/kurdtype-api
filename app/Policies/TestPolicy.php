<?php

namespace App\Policies;

use App\Models\Test;
use App\Models\User;

class TestPolicy
{
    /**
     * Only the person who created a test can start its clock.
     */
    public function start(User $user, Test $test): bool
    {
        return $test->user()->is($user);
    }

    /**
     * Only the person who created a test can finish it.
     */
    public function finish(User $user, Test $test): bool
    {
        return $test->user()->is($user);
    }
}
