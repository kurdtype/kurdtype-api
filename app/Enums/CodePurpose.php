<?php

namespace App\Enums;

/**
 * What a verification code is for: confirming a new account's address, or
 * resetting a forgotten password.
 */
enum CodePurpose: string
{
    case Verify = 'verify';
    case Reset = 'reset';
}
