<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Domain\Repository;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Tracks uploaded files (table tx_uppload_upload): when they were uploaded, whether they were submitted with a form
 * and with which stored Powermail mail.
 */
final class UploadRepository
{
    public const TABLE = 'tx_uppload_upload';

    private const MAIL_TABLE = 'tx_powermail_domain_model_mail';

    public const REASON_NOT_SUBMITTED = 'not submitted';

    public const REASON_NO_MAIL = 'no stored mail';

    public const REASON_MAX_AGE = 'maximum age';

    public function __construct(private readonly ConnectionPool $connectionPool) {}

    /**
     * @param int $fileUid Uid of the sys_file record
     * @param string $folder Combined identifier of the upload folder, e.g. "1:/form_uploads/"
     * @param string $url URL returned to the client (value of the form field)
     */
    public function add(int $fileUid, string $folder, string $url, int $now): void
    {
        $this->getConnection()->insert(self::TABLE, [
            'crdate' => $now,
            'file' => $fileUid,
            'folder' => $folder,
            'url' => $url,
            'url_hash' => self::hashUrl($url),
        ]);
    }

    /**
     * Mark the uploads with these URLs as submitted with a form.
     *
     * @param string[] $urls Values of the image upload fields
     * @param int $mailUid Uid of the stored Powermail mail, 0 if the mail was not stored
     * @return int Number of updated uploads
     */
    public function markSubmitted(array $urls, int $mailUid, int $now): int
    {
        if ($urls === []) {
            return 0;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return (int)$queryBuilder
            ->update(self::TABLE)
            ->set('submitted', $now)
            ->set('mail', $mailUid)
            ->where($queryBuilder->expr()->in(
                'url_hash',
                $queryBuilder->createNamedParameter(array_map(self::hashUrl(...), array_values($urls)), ArrayParameterType::STRING)
            ))
            ->executeStatement();
    }

    /**
     * Uploads that may be deleted, oldest first, each with the reason.
     *
     * - not submitted with a form and older than $minAgeSeconds,
     * - with $withoutMail: submitted, but no stored (not deleted) Powermail mail references them, older than $minAgeSeconds,
     * - with $maxAgeSeconds > 0: every upload older than $maxAgeSeconds.
     *
     * @return list<array{uid: int, file: int, folder: string, url: string, crdate: int, reason: string}>
     * @throws Exception
     */
    public function findDeletable(int $minAgeSeconds, bool $withoutMail, int $maxAgeSeconds, int $now): array
    {
        $minAgeBefore = $now - max(0, $minAgeSeconds);
        $maxAgeBefore = $maxAgeSeconds > 0 ? $now - $maxAgeSeconds : 0;

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $result = $queryBuilder
            ->select('upload.uid', 'upload.file', 'upload.folder', 'upload.url', 'upload.crdate', 'upload.submitted')
            ->addSelect('mail.uid AS mail_uid')
            ->from(self::TABLE, 'upload')
            ->leftJoin(
                'upload',
                self::MAIL_TABLE,
                'mail',
                (string)$queryBuilder->expr()->and(
                    $queryBuilder->expr()->eq('mail.uid', $queryBuilder->quoteIdentifier('upload.mail')),
                    $queryBuilder->expr()->gt('upload.mail', 0),
                    // hidden mails (double opt-in not confirmed yet) count as stored
                    $queryBuilder->expr()->eq('mail.deleted', 0)
                )
            )
            ->where($queryBuilder->expr()->lt(
                'upload.crdate',
                $queryBuilder->createNamedParameter(max($minAgeBefore, $maxAgeBefore), ParameterType::INTEGER)
            ))
            ->orderBy('upload.crdate')
            ->addOrderBy('upload.uid')
            ->executeQuery();

        $uploads = [];
        while ($row = $result->fetchAssociative()) {
            $created = (int)$row['crdate'];
            $reason = match (true) {
                $maxAgeBefore > 0 && $created < $maxAgeBefore => self::REASON_MAX_AGE,
                $created >= $minAgeBefore => null,
                (int)$row['submitted'] === 0 => self::REASON_NOT_SUBMITTED,
                $withoutMail && (int)($row['mail_uid'] ?? 0) === 0 => self::REASON_NO_MAIL,
                default => null,
            };
            if ($reason !== null) {
                $uploads[] = [
                    'uid' => (int)$row['uid'],
                    'file' => (int)$row['file'],
                    'folder' => (string)$row['folder'],
                    'url' => (string)$row['url'],
                    'crdate' => $created,
                    'reason' => $reason,
                ];
            }
        }

        return $uploads;
    }

    /**
     * Identifiers (e.g. "/form_uploads/a.png") of the tracked files in a storage.
     *
     * @return list<string>
     * @throws Exception
     */
    public function getTrackedFileIdentifiers(int $storageUid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return array_map('strval', $queryBuilder
            ->select('file.identifier')
            ->from(self::TABLE, 'upload')
            ->join('upload', 'sys_file', 'file', $queryBuilder->expr()->eq('file.uid', $queryBuilder->quoteIdentifier('upload.file')))
            ->where($queryBuilder->expr()->eq('file.storage', $queryBuilder->createNamedParameter($storageUid, ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchFirstColumn());
    }

    /**
     * Remove the records of uploads whose file was deleted in the meantime (e.g. in the file list module).
     *
     * @return int Number of removed records
     * @throws Exception
     */
    public function removeRecordsOfDeletedFiles(): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $uids = $queryBuilder
            ->select('upload.uid')
            ->from(self::TABLE, 'upload')
            ->leftJoin('upload', 'sys_file', 'file', $queryBuilder->expr()->eq('file.uid', $queryBuilder->quoteIdentifier('upload.file')))
            ->where($queryBuilder->expr()->isNull('file.uid'))
            ->executeQuery()
            ->fetchFirstColumn();

        $removed = 0;
        foreach (array_chunk(array_map('intval', $uids), 500) as $chunk) {
            $deleteQueryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
            $removed += (int)$deleteQueryBuilder
                ->delete(self::TABLE)
                ->where($deleteQueryBuilder->expr()->in(
                    'uid',
                    $deleteQueryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)
                ))
                ->executeStatement();
        }

        return $removed;
    }

    public function remove(int $uid): void
    {
        $this->getConnection()->delete(self::TABLE, ['uid' => $uid]);
    }

    public static function hashUrl(string $url): string
    {
        return sha1($url);
    }

    private function getConnection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE);
    }
}
