<?php

namespace App\Enums;

enum TestStatus: string
{
    case Ready = 'ready';
    case Started = 'started';
    case Completed = 'completed';
    case Rejected = 'rejected';
}
