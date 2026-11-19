<?php

namespace App\Enums;

/**
 * Where a verification code is delivered.
 */
enum CodeChannel: string
{
    case Email = 'email';
    case Whatsapp = 'whatsapp';
}
