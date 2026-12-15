<?php

declare(strict_types=1);

namespace EHAERER\Uppload\Tests\Functional\Middleware;

/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use EHAERER\Uppload\Middleware\Upload;
use EHAERER\Uppload\Security\UploadToken;
use EHAERER\Uppload\Session\UploadSession;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Controller\FileDumpController;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Session\UserSession;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Upload endpoint with the real DI container, database and FAL storage "1:" (fileadmin/).
 */
final class UploadTest extends FunctionalTestCase
{
    private const FRONTEND_USER_ID = 7;

    protected array $testExtensionsToLoad = [
        'in2code/powermail',
        'ehaerer/uppload',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'uppload' => [
                'frontend_user_required' => '1',
                'frontend_user_groups' => '',
                'upload_path' => '1:form_uploads',
                'save_session' => '1',
                'file_extensions' => 'jpg,png,jpeg',
                'check_mime' => '1',
                'reencode_images' => '1',
                'random_file_name' => '1',
                'obscure_dir' => '0',
                'max_file_size' => '10240',
                'max_image_width' => '2000',
                'max_image_height' => '2000',
                'rate_limit' => '0',
            ],
        ],
    ];

    private string $fixturePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        // base path of the not public storage 2
        GeneralUtility::mkdir($this->instancePath . '/protected');
        $this->fixturePath = $this->instancePath . '/typo3temp/var/tests/uppload-fixtures';
        @mkdir($this->fixturePath, 0777, true);
    }

    #[Test]
    public function otherRequestsArePassedOn(): void
    {
        $response = $this->get(Upload::class)->process(new ServerRequest('https://example.com/', 'GET'), $this->getHandler());

        // answered by the next handler
        self::assertSame(204, $response->getStatusCode());
    }

    #[Test]
    public function uploadRequiresPost(): void
    {
        $response = $this->process($this->createRequest('GET'));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('POST', $response->getHeaderLine('Allow'));
    }

    #[Test]
    public function uploadWithoutValidTokenIsRejected(): void
    {
        $response = $this->process($this->createRequest('POST', $this->createImageFile('photo.png'), token: 'invalid'));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('invalid_request_token', $this->getJson($response)['error']['messageKey']);
    }

    #[Test]
    public function rejectedUploadOfVisitorCreatesNoSession(): void
    {
        $frontendUser = $this->createFrontendUser(0);
        $request = $this->createRequest('POST', $this->createImageFile('photo.png'))
            ->withAttribute('frontend.user', $frontendUser);

        $response = $this->process($request);

        self::assertSame(403, $response->getStatusCode());
        // no session data, so TYPO3 does not persist an anonymous session (one per request without cookie otherwise)
        self::assertSame([], $frontendUser->getSession()->getData());
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('fe_sessions')->count('*', 'fe_sessions', []));
    }

    #[Test]
    public function uploadWithoutLoginIsRejectedByDefault(): void
    {
        $response = $this->process($this->createRequest('POST', $this->createImageFile('photo.png'), $this->createToken(0)));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('authentication', $this->getJson($response)['error']['messageKey']);
        self::assertDirectoryDoesNotExist($this->instancePath . '/fileadmin/form_uploads');
    }

    #[Test]
    public function uploadIsRestrictedToTheConfiguredFrontendUserGroups(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['uppload']['frontend_user_groups'] = '5';
        $member = $this->createRequest('POST', $this->createImageFile('photo.png'), $this->createToken(self::FRONTEND_USER_ID))
            ->withAttribute('frontend.user', $this->createFrontendUser(groupIds: [3, 5]));
        $otherUser = $this->createRequest('POST', $this->createImageFile('photo.png'), $this->createToken(self::FRONTEND_USER_ID))
            ->withAttribute('frontend.user', $this->createFrontendUser(groupIds: [3]));

        $response = $this->process($otherUser);
        self::assertSame(403, $response->getStatusCode());
        self::assertSame('authorization', $this->getJson($response)['error']['messageKey']);

        $response = $this->process($member);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
    }

    #[Test]
    public function tokenRequestOfUserNotInAnAllowedGroupIsRejected(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['uppload']['frontend_user_groups'] = '5';
        $request = (new ServerRequest('https://example.com/?uppload=token', 'GET'))
            ->withQueryParams(['uppload' => 'token'])
            ->withAttribute('frontend.user', $this->createFrontendUser(groupIds: [3]));

        $response = $this->process($request);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('authorization', $this->getJson($response)['error']['messageKey']);
    }

    #[Test]
    public function tokenRequestWithoutLoginIsRejected(): void
    {
        $response = $this->process((new ServerRequest('https://example.com/?uppload=token', 'GET'))->withQueryParams(['uppload' => 'token']));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('authentication', $this->getJson($response)['error']['messageKey']);
    }

    #[Test]
    public function tokenRequestReturnsValidTokenForLoggedInUser(): void
    {
        $request = (new ServerRequest('https://example.com/?uppload=token', 'GET'))
            ->withQueryParams(['uppload' => 'token'])
            ->withAttribute('frontend.user', $this->createFrontendUser());

        $response = $this->process($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($this->get(UploadToken::class)->isValid($this->getJson($response)['token'], self::FRONTEND_USER_ID));
    }

    #[Test]
    public function imageGetsARandomFileNameByDefault(): void
    {
        $frontendUser = $this->createFrontendUser();
        $request = $this->createRequest('POST', $this->createImageFile('my photo.png'), $this->createToken(self::FRONTEND_USER_ID))
            ->withAttribute('frontend.user', $frontendUser);

        $response = $this->process($request);
        $json = $this->getJson($response);

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertMatchesRegularExpression('#^http://example\.com/fileadmin/form_uploads/[0-9a-f]{32}\.png$#', $json['url']);
        self::assertFileExists($this->instancePath . parse_url($json['url'], PHP_URL_PATH));
        self::assertSame([$json['url']], $frontendUser->getSessionData(UploadSession::KEY_FILES));
    }

    #[Test]
    public function imageOfLoggedInUserIsAddedToTheUploadFolderAndSession(): void
    {
        // keep the client file name
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['uppload']['random_file_name'] = '0';
        $frontendUser = $this->createFrontendUser();
        $request = $this->createRequest('POST', $this->createImageFile('my photo.png'), $this->createToken(self::FRONTEND_USER_ID))
            ->withAttribute('frontend.user', $frontendUser);

        $response = $this->process($request);
        $json = $this->getJson($response);

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('http://example.com/fileadmin/form_uploads/my_photo.png', $json['url']);
        self::assertFileExists($this->instancePath . '/fileadmin/form_uploads/my_photo.png');
        self::assertSame([$json['url']], $frontendUser->getSessionData(UploadSession::KEY_FILES));
        // indexed by FAL
        $row = $this->getConnectionPool()->getConnectionForTable('sys_file')
            ->select(['identifier'], 'sys_file', ['storage' => 1, 'name' => 'my_photo.png'])->fetchAssociative();
        self::assertSame('/form_uploads/my_photo.png', $row['identifier'] ?? null);
        // tracked for the cleanup command, not submitted yet
        $upload = $this->getConnectionPool()->getConnectionForTable('tx_uppload_upload')
            ->select(['file', 'folder', 'url', 'submitted', 'mail'], 'tx_uppload_upload', [])->fetchAllAssociative();
        self::assertCount(1, $upload);
        self::assertSame($json['url'], $upload[0]['url']);
        self::assertSame('1:/form_uploads/', $upload[0]['folder']);
        self::assertSame(0, (int)$upload[0]['submitted']);
        self::assertGreaterThan(0, (int)$upload[0]['file']);
    }

    #[Test]
    public function imageInNotPublicStorageGetsASignedLinkAndIsDeliveredWithSecurityHeaders(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['uppload']['upload_path'] = '2:form_uploads';
        $frontendUser = $this->createFrontendUser();
        $request = $this->createRequest('POST', $this->createImageFile('photo.png'), $this->createToken(self::FRONTEND_USER_ID))
            ->withAttribute('frontend.user', $frontendUser);

        $response = $this->process($request);
        $url = $this->getJson($response)['url'];

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        // signed link of TYPO3 instead of a URL of the web server
        self::assertMatchesRegularExpression('#^http://example\.com/index\.php\?eID=dumpFile&t=f&f=\d+&token=[0-9a-f]{40}$#', $url);
        self::assertSame([$url], $frontendUser->getSessionData(UploadSession::KEY_FILES));
        $files = glob($this->instancePath . '/protected/form_uploads/*.png') ?: [];
        self::assertCount(1, $files);
        self::assertSame($url, $this->getConnectionPool()->getConnectionForTable('tx_uppload_upload')
            ->select(['url'], 'tx_uppload_upload', [])->fetchOne());

        parse_str((string)parse_url($url, PHP_URL_QUERY), $queryParams);
        $dumpRequest = (new ServerRequest($url, 'GET'))->withQueryParams($queryParams);
        $dumpResponse = $this->get(FileDumpController::class)->dumpAction($dumpRequest);

        self::assertSame(200, $dumpResponse->getStatusCode());
        self::assertSame('image/png', $dumpResponse->getHeaderLine('Content-Type'));
        self::assertSame('nosniff', $dumpResponse->getHeaderLine('X-Content-Type-Options'));
        self::assertStringContainsString('sandbox', $dumpResponse->getHeaderLine('Content-Security-Policy'));
        self::assertSame('noindex, nofollow', $dumpResponse->getHeaderLine('X-Robots-Tag'));
        self::assertStringStartsWith('inline', $dumpResponse->getHeaderLine('Content-Disposition'));
        self::assertSame((string)file_get_contents($files[0]), $this->getBody($dumpResponse));

        // manipulated file uid: token no longer valid
        $queryParams['f'] = (string)((int)$queryParams['f'] + 1);
        self::assertSame(403, $this->get(FileDumpController::class)->dumpAction($dumpRequest->withQueryParams($queryParams))->getStatusCode());
    }

    #[Test]
    public function fileWithContentNotMatchingItsExtensionIsRejectedAndNotStored(): void
    {
        $file = $this->fixturePath . '/fake.png';
        file_put_contents($file, '<?php echo "not an image";');
        $request = $this->createRequest('POST', new UploadedFile($file, (int)filesize($file), UPLOAD_ERR_OK, 'fake.png', 'image/png'), $this->createToken(self::FRONTEND_USER_ID))
            ->withAttribute('frontend.user', $this->createFrontendUser());

        $response = $this->process($request);

        self::assertSame(415, $response->getStatusCode());
        self::assertSame('invalid_mime_type', $this->getJson($response)['error']['messageKey']);
        // rejected by the check of the extension in the temporary location (2244399629 would be the TYPO3 core check in FAL)
        self::assertSame(2244399627, $this->getJson($response)['error']['code']);
        self::assertFileDoesNotExist($this->instancePath . '/fileadmin/form_uploads/fake.png');
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('tx_uppload_upload')->count('*', 'tx_uppload_upload', []));
    }

    #[Test]
    public function dataHiddenInAnImageIsRemovedBeforeItIsStored(): void
    {
        $file = $this->createImageFile('polyglot.png');
        $path = $file->getStream()->getMetadata('uri');
        self::assertIsString($path);
        file_put_contents($path, '<html><script>alert(1)</script></html>', FILE_APPEND);
        $request = $this->createRequest('POST', new UploadedFile($path, (int)filesize($path), UPLOAD_ERR_OK, 'polyglot.png', 'image/png'), $this->createToken(self::FRONTEND_USER_ID))
            ->withAttribute('frontend.user', $this->createFrontendUser());

        $response = $this->process($request);

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $storedFile = $this->instancePath . parse_url($this->getJson($response)['url'], PHP_URL_PATH);
        self::assertSame(IMAGETYPE_PNG, getimagesize($storedFile)[2] ?? null);
        self::assertStringNotContainsString('<script>', (string)file_get_contents($storedFile));
    }

    #[Test]
    public function fileWithForbiddenExtensionIsRejected(): void
    {
        $request = $this->createRequest('POST', $this->createImageFile('image.svg'), $this->createToken(self::FRONTEND_USER_ID))
            ->withAttribute('frontend.user', $this->createFrontendUser());

        $response = $this->process($request);

        self::assertSame(415, $response->getStatusCode());
        self::assertSame('invalid_file_extension', $this->getJson($response)['error']['messageKey']);
    }

    #[Test]
    public function imageLargerThanTheConfiguredDimensionsIsRejected(): void
    {
        $request = $this->createRequest('POST', $this->createImageFile('large.png', 2001, 10), $this->createToken(self::FRONTEND_USER_ID))
            ->withAttribute('frontend.user', $this->createFrontendUser());

        $response = $this->process($request);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('invalid_image_dimensions', $this->getJson($response)['error']['messageKey']);
    }

    private function process(ServerRequestInterface $request): ResponseInterface
    {
        return $this->get(Upload::class)->process($request, $this->getHandler());
    }

    private function createRequest(string $method, ?UploadedFile $file = null, string $token = ''): ServerRequestInterface
    {
        $request = (new ServerRequest('https://example.com/?uppload=1', $method))
            ->withQueryParams(['uppload' => '1'])
            ->withAttribute('normalizedParams', new NormalizedParams(['HTTP_HOST' => 'example.com', 'REMOTE_ADDR' => '127.0.0.1', 'SCRIPT_NAME' => '/index.php'], [], '', ''));
        if ($file !== null) {
            $request = $request->withUploadedFiles(['file' => $file]);
        }

        return $token === '' ? $request : $request->withHeader(UploadToken::HEADER, $token);
    }

    private function createToken(int $frontendUserId): string
    {
        return $this->get(UploadToken::class)->create($frontendUserId);
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function createImageFile(string $clientFileName, int $width = 2, int $height = 2): UploadedFile
    {
        $path = $this->fixturePath . '/' . bin2hex(random_bytes(6));
        imagepng(imagecreatetruecolor($width, $height), $path);

        return new UploadedFile($path, (int)filesize($path), UPLOAD_ERR_OK, $clientFileName, 'image/png');
    }

    /**
     * Frontend user authentication with a new session; $userId 0 = visitor who is not logged in.
     *
     * @param list<int> $groupIds Uids of the frontend user groups of the user
     */
    private function createFrontendUser(int $userId = self::FRONTEND_USER_ID, array $groupIds = [1]): FrontendUserAuthentication
    {
        $frontendUser = new FrontendUserAuthentication();
        $frontendUser->initializeUserSessionManager();
        $frontendUser->user = $userId > 0 ? ['uid' => $userId, 'username' => 'tester'] : null;
        $frontendUser->userGroups = $userId > 0 ? array_fill_keys($groupIds, []) : [];
        $session = new \ReflectionProperty($frontendUser, 'userSession');
        $session->setValue($frontendUser, UserSession::createNonFixated(bin2hex(random_bytes(16))));

        return $frontendUser;
    }

    /**
     * @return array<string, mixed>
     */
    private function getJson(ResponseInterface $response): array
    {
        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function getBody(ResponseInterface $response): string
    {
        $body = $response->getBody();
        $body->rewind();

        return $body->getContents();
    }

    private function getHandler(): RequestHandlerInterface
    {
        return new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(null, 204);
            }
        };
    }
}
