<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The code was generated but could not be handed to the mail transport.
 *
 * It extends RuntimeException only so existing catch blocks keep compiling;
 * every caller that cares should catch this class first, because it means
 * "delivery failed", not "you asked too often".
 */
class OtpDeliveryException extends RuntimeException
{
}
