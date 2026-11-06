<?php

namespace App\Policies;

use App\Models\Test;
use App\Models\User;

class TestPolicy
{
    /**
     * Only the person who started a test can finish it.
     */
    public function finish(User $user, Test $test): bool
    {
        return $test->user()->is($user);
    }
}
