<?php

namespace EHAERER\Uppload\Exception\InvalidArgument;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Exception\InvalidArgumentException;

class RateLimitExceededException extends InvalidArgumentException
{
    /**
     * Seconds until the next upload is allowed (for the "Retry-After" header)
     */
    public int $retryAfter = 0;
}
