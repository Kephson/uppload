<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Tests\Unit\Security;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Security\UploadToken;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class UploadTokenTest extends UnitTestCase
{
    private const NOW = 1_800_000_000;

    private UploadToken $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'uppload-unit-test-encryption-key';
        $this->subject = new UploadToken(new HashService());
    }

    #[Test]
    public function createdTokenIsValidForTheSameUser(): void
    {
        $token = $this->subject->create(42, self::NOW);

        self::assertMatchesRegularExpression('/^\d+\.[0-9a-f]{40}$/', $token);
        self::assertTrue($this->subject->isValid($token, 42, self::NOW));
        // not logged in = user 0
        self::assertTrue($this->subject->isValid($this->subject->create(0, self::NOW), 0, self::NOW));
    }

    #[Test]
    public function tokenIsInvalidForAnotherUser(): void
    {
        $token = $this->subject->create(42, self::NOW);

        self::assertFalse($this->subject->isValid($token, 43, self::NOW));
        self::assertFalse($this->subject->isValid($token, 0, self::NOW));
    }

    #[Test]
    public function tokenExpiresAfterItsLifetime(): void
    {
        $token = $this->subject->create(42, self::NOW);

        self::assertTrue($this->subject->isValid($token, 42, self::NOW + UploadToken::LIFETIME));
        self::assertFalse($this->subject->isValid($token, 42, self::NOW + UploadToken::LIFETIME + 1));
    }

    #[Test]
    public function manipulatedOrMalformedTokensAreInvalid(): void
    {
        [$expires, $signature] = explode('.', $this->subject->create(42, self::NOW));

        // extended lifetime with the old signature
        self::assertFalse($this->subject->isValid(((int)$expires + 3600) . '.' . $signature, 42, self::NOW));
        self::assertFalse($this->subject->isValid($expires . '.' . strrev($signature), 42, self::NOW));
        self::assertFalse($this->subject->isValid('', 42, self::NOW));
        self::assertFalse($this->subject->isValid('garbage', 42, self::NOW));
        self::assertFalse($this->subject->isValid($expires . '.' . strtoupper($signature), 42, self::NOW));
    }

    #[Test]
    public function tokensDependOnTheEncryptionKey(): void
    {
        $token = $this->subject->create(42, self::NOW);
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'another-encryption-key';

        self::assertFalse($this->subject->isValid($token, 42, self::NOW));
    }
}
