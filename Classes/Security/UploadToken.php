<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Security;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use TYPO3\CMS\Core\Crypto\HashService;

/**
 * Signed token that authorizes uploads to the upload endpoint.
 *
 * The token is rendered into the form (partial) and sent by the JavaScript in the header "X-Uppload-Token". It is
 * signed with the TYPO3 encryption key, bound to the frontend user (0 for visitors who are not logged in) and expires
 * after LIFETIME seconds. Requests without a valid token are rejected: other websites can not upload in the name of a
 * logged-in user (CSRF), because they can neither read the form nor the token endpoint (same-origin policy).
 *
 * It is no protection against scripts: any client can load the form or request a token with "?uppload=token" for
 * its own session. Abuse is limited by the login requirement, "frontend_user_groups" and the rate limit.
 *
 * Format: "<expires>.<hmac>"
 */
final class UploadToken
{
    public const HEADER = 'X-Uppload-Token';

    /**
     * Lifetime in seconds (24 hours)
     */
    public const LIFETIME = 86400;

    private const HMAC_SECRET = self::class;

    public function __construct(private readonly HashService $hashService) {}

    public function create(int $frontendUserId, ?int $now = null): string
    {
        $expires = ($now ?? time()) + self::LIFETIME;

        return $expires . '.' . $this->sign($expires, $frontendUserId);
    }

    public function isValid(string $token, int $frontendUserId, ?int $now = null): bool
    {
        if (!preg_match('/^(\d{1,12})\.([0-9a-f]{40})$/', $token, $matches)) {
            return false;
        }
        $expires = (int)$matches[1];
        if ($expires < ($now ?? time())) {
            return false;
        }

        return hash_equals($this->sign($expires, $frontendUserId), $matches[2]);
    }

    private function sign(int $expires, int $frontendUserId): string
    {
        return $this->hashService->hmac('uppload-upload|' . $expires . '|' . $frontendUserId, self::HMAC_SECRET);
    }
}
