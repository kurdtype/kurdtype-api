<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The delivery service rejected a login code, so sending it again cannot help.
 */
class OtpDeliveryRefused extends RuntimeException {}
