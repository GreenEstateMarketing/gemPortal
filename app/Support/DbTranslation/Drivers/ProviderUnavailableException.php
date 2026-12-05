<?php

namespace App\Support\DbTranslation\Drivers;

use RuntimeException;

/**
 * The provider refused the request for a reason that has nothing to do with
 * the text: bad/missing key (401/403), rate limit (429), timeout or server
 * error (5xx). The processor stops the run and leaves rows pending without
 * counting a failed attempt against them.
 */
class ProviderUnavailableException extends RuntimeException
{
    public static function isUnavailableStatus(int $status): bool
    {
        return in_array($status, [401, 403, 408, 429], true) || $status >= 500;
    }
}
