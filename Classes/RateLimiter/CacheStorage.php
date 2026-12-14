<?php

declare(strict_types=1);

namespace EHAERER\Uppload\RateLimiter;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

/**
 * Rate limiter storage in a TYPO3 cache (cache "uppload_ratelimiter", see ext_localconf.php).
 *
 * Own implementation, because TYPO3's CachingFrameworkStorage is marked as internal.
 */
final class CacheStorage implements StorageInterface
{
    public const CACHE_IDENTIFIER = 'uppload_ratelimiter';

    public function __construct(private readonly FrontendInterface $cache)
    {
    }

    public function save(LimiterStateInterface $limiterState): void
    {
        $this->cache->set(
            sha1($limiterState->getId()),
            $limiterState,
            [],
            max(1, $limiterState->getExpirationTime() ?? 3600)
        );
    }

    public function fetch(string $limiterStateId): ?LimiterStateInterface
    {
        $state = $this->cache->get(sha1($limiterStateId));

        return $state instanceof LimiterStateInterface ? $state : null;
    }

    public function delete(string $limiterStateId): void
    {
        $this->cache->remove(sha1($limiterStateId));
    }
}
