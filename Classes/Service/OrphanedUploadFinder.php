<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Service;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use EHAERER\Uppload\Utility\Filesystem;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Folder;

/**
 * Finds uploaded files that are not referenced by any stored Powermail mail.
 *
 * Powermail stores the URL of an uploaded image as answer value (e.g. "/fileadmin/form_uploads/image.png", or the signed
 * link "/index.php?eID=dumpFile&t=f&f=123&token=…" of a not public storage). A file is referenced if any answer of a not
 * deleted mail contains its URL, independent of the field type.
 */
final class OrphanedUploadFinder
{
    public function __construct(private readonly ConnectionPool $connectionPool) {}

    /**
     * Files in the upload folder (incl. subfolders) that are older than $minAgeSeconds and not referenced.
     *
     * @return list<array{identifier: string, relativePath: string, size: int, modified: int}>
     * @throws Exception
     */
    public function findOrphanedFiles(Folder $folder, int $minAgeSeconds, ?int $now = null): array
    {
        $referenced = array_fill_keys($this->getReferencedRelativePaths($folder), true);
        $maxModified = ($now ?? time()) - max(0, $minAgeSeconds);
        $orphaned = [];
        foreach ($this->getFiles($folder) as $relativePath => $file) {
            if ($file->getMTime() > $maxModified || isset($referenced[$relativePath])) {
                continue;
            }
            $orphaned[] = [
                'identifier' => rtrim($folder->getIdentifier(), '/') . '/' . $relativePath,
                'relativePath' => $relativePath,
                'size' => (int)$file->getSize(),
                'modified' => (int)$file->getMTime(),
            ];
        }
        usort($orphaned, static fn(array $a, array $b): int => strcmp($a['relativePath'], $b['relativePath']));

        return $orphaned;
    }

    /**
     * Empty subfolders of the upload folder (e.g. left over random folders of "obscure_dir"), deepest first.
     *
     * @return list<string> Folder identifiers
     */
    public function findEmptySubFolders(Folder $folder): array
    {
        $basePath = Filesystem::getAbsoluteFolderPath($folder);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($basePath, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        $empty = [];
        $emptyPaths = [];
        foreach ($iterator as $item) {
            if (!$item->isDir() || $item->isLink()) {
                continue;
            }
            $relativePath = substr($item->getPathname(), strlen($basePath) + 1);
            if ($this->isHidden($relativePath)) {
                continue;
            }
            // Empty, or only containing subfolders that are empty themselves (children are visited first)
            $isEmpty = true;
            // the key is the path name (FilesystemIterator::KEY_AS_PATHNAME)
            foreach (new \FilesystemIterator($item->getPathname()) as $childPath => $child) {
                if (!isset($emptyPaths[$childPath])) {
                    $isEmpty = false;
                    break;
                }
            }
            if ($isEmpty) {
                $emptyPaths[$item->getPathname()] = true;
                $empty[] = rtrim($folder->getIdentifier(), '/') . '/' . $relativePath . '/';
            }
        }

        return $empty;
    }

    /**
     * Relative paths (inside the upload folder, URL-decoded) of all files referenced by answers of not deleted mails.
     *
     * @return list<string>
     * @throws Exception
     */
    public function getReferencedRelativePaths(Folder $folder): array
    {
        $paths = array_fill_keys($this->getRelativePathsOfReferencedFileUids($folder), true);
        $folderUrlPath = self::getFolderUrlPath($folder);
        if ($folderUrlPath === '') {
            // Not public storage: files are only referenced by signed links
            return array_keys($paths);
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_powermail_domain_model_answer');
        // Hidden mails (e.g. double opt-in not confirmed yet) still reference their files, deleted ones do not
        $queryBuilder->getRestrictions()->removeAll();
        $result = $queryBuilder
            ->select('answer.value')
            ->from('tx_powermail_domain_model_answer', 'answer')
            ->join(
                'answer',
                'tx_powermail_domain_model_mail',
                'mail',
                $queryBuilder->expr()->eq('mail.uid', $queryBuilder->quoteIdentifier('answer.mail'))
            )
            ->where(
                $queryBuilder->expr()->eq('answer.deleted', 0),
                $queryBuilder->expr()->eq('mail.deleted', 0),
                $queryBuilder->expr()->like(
                    'answer.value',
                    $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards('/' . $folderUrlPath . '/') . '%')
                )
            )
            ->executeQuery();

        while (($value = $result->fetchOne()) !== false) {
            $relativePath = self::getRelativePath((string)$value, $folderUrlPath);
            if ($relativePath !== null) {
                $paths[$relativePath] = true;
            }
        }

        return array_keys($paths);
    }

    /**
     * Relative paths of the files in the folder that are referenced by signed links of TYPO3 (eID "dumpFile", file uid
     * in the parameter "f") in answers of not deleted mails.
     *
     * @return list<string>
     * @throws Exception
     */
    private function getRelativePathsOfReferencedFileUids(Folder $folder): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_powermail_domain_model_answer');
        $queryBuilder->getRestrictions()->removeAll();
        $result = $queryBuilder
            ->select('answer.value')
            ->from('tx_powermail_domain_model_answer', 'answer')
            ->join(
                'answer',
                'tx_powermail_domain_model_mail',
                'mail',
                $queryBuilder->expr()->eq('mail.uid', $queryBuilder->quoteIdentifier('answer.mail'))
            )
            ->where(
                $queryBuilder->expr()->eq('answer.deleted', 0),
                $queryBuilder->expr()->eq('mail.deleted', 0),
                $queryBuilder->expr()->like('answer.value', $queryBuilder->createNamedParameter('%eID=dumpFile%'))
            )
            ->executeQuery();
        $fileUids = [];
        while (($value = $result->fetchOne()) !== false) {
            $fileUid = self::getFileUidOfSignedLink((string)$value);
            if ($fileUid !== null) {
                $fileUids[$fileUid] = $fileUid;
            }
        }

        $folderIdentifier = rtrim($folder->getIdentifier(), '/') . '/';
        $paths = [];
        foreach (array_chunk(array_values($fileUids), 500) as $chunk) {
            $fileQueryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file');
            $fileQueryBuilder->getRestrictions()->removeAll();
            $identifiers = $fileQueryBuilder
                ->select('identifier')
                ->from('sys_file')
                ->where(
                    $fileQueryBuilder->expr()->in('uid', $fileQueryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)),
                    $fileQueryBuilder->expr()->eq('storage', $fileQueryBuilder->createNamedParameter($folder->getStorage()->getUid(), ParameterType::INTEGER))
                )
                ->executeQuery()
                ->fetchFirstColumn();
            foreach ($identifiers as $identifier) {
                if (str_starts_with((string)$identifier, $folderIdentifier)) {
                    $paths[] = substr((string)$identifier, strlen($folderIdentifier));
                }
            }
        }

        return $paths;
    }

    /**
     * File uid of a signed link of TYPO3 for a file ("…?eID=dumpFile&t=f&f=123&token=…"), null for other values.
     */
    public static function getFileUidOfSignedLink(string $url): ?int
    {
        // not parse_url(): it fails for URLs without host
        $query = (string)strstr(explode('#', html_entity_decode(trim($url)), 2)[0], '?');
        parse_str(substr($query, 1), $parameters);
        if (($parameters['eID'] ?? null) !== 'dumpFile' || ($parameters['t'] ?? null) !== 'f') {
            return null;
        }
        $fileUid = $parameters['f'] ?? null;

        return is_string($fileUid) && ctype_digit($fileUid) && (int)$fileUid > 0 ? (int)$fileUid : null;
    }

    /**
     * URL path of the folder without leading / trailing slash, e.g. "fileadmin/form_uploads" (URL-encoded).
     */
    public static function getFolderUrlPath(Folder $folder): string
    {
        return trim((string)parse_url((string)$folder->getPublicUrl(), PHP_URL_PATH), '/');
    }

    /**
     * Relative path inside the upload folder for a stored URL, e.g. "/cms/fileadmin/form_uploads/abc/image.png"
     * → "abc/image.png" for the folder URL path "fileadmin/form_uploads". Null if the URL is not inside the folder.
     */
    public static function getRelativePath(string $url, string $folderUrlPath): ?string
    {
        $path = '/' . ltrim((string)parse_url(trim($url), PHP_URL_PATH), '/');
        $needle = '/' . trim($folderUrlPath, '/') . '/';
        $position = strpos($path, $needle);
        if ($folderUrlPath === '' || $position === false) {
            return null;
        }
        $relativePath = rawurldecode(substr($path, $position + strlen($needle)));
        if ($relativePath === '' || str_contains('/' . $relativePath . '/', '/../')) {
            return null;
        }

        return $relativePath;
    }

    /**
     * @return iterable<string, \SplFileInfo> Files keyed by their path relative to the upload folder
     */
    private function getFiles(Folder $folder): iterable
    {
        $basePath = Filesystem::getAbsoluteFolderPath($folder);
        if (!is_dir($basePath)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($basePath, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }
            $relativePath = str_replace('\\', '/', substr($file->getPathname(), strlen($basePath) + 1));
            if (!$this->isHidden($relativePath)) {
                yield $relativePath => $file;
            }
        }
    }

    /**
     * Hidden files and folders (e.g. ".htaccess", TYPO3's "_processed_") are never touched.
     */
    private function isHidden(string $relativePath): bool
    {
        foreach (explode('/', $relativePath) as $segment) {
            if (str_starts_with($segment, '.') || $segment === '_processed_' || $segment === '_temp_') {
                return true;
            }
        }

        return false;
    }
}
