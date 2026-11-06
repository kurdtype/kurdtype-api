<?php

namespace App\Enums;

enum TestStatus: string
{
    case Started = 'started';
    case Completed = 'completed';
    case Rejected = 'rejected';
}
