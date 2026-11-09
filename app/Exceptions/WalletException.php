<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business-rule violation in the client wallet (advance / security deposit).
 * The message is safe to show to the staff member.
 */
class WalletException extends RuntimeException
{
}
