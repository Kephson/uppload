<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Exception\InvalidArgument;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgumentException;
use Throwable;

final class RateLimitExceededException extends InvalidArgumentException
{
    /**
     * @param int $retryAfter Seconds until the next upload is allowed (for the "Retry-After" header)
     */
    public function __construct(string $message, int $code, public readonly int $retryAfter = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
