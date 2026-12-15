..  _developer:

==============
For developers
==============

..  _developer-endpoint:

Upload endpoint
===============

The upload is handled by the PSR-15 middleware
:php:`EHAERER\Uppload\Middleware\Upload` in the frontend middleware stack
(after ``typo3/cms-frontend/authentication``, before
``typo3/cms-frontend/base-redirect-resolver`` and
``typo3/cms-redirects/redirecthandler``). It handles requests with the parameter
``uppload=1`` in the query string or the body. All other requests are passed
on.

Request
    :http:`POST /?uppload=1` as ``multipart/form-data`` with the image in the
    field ``file`` and the upload token in the header ``X-Uppload-Token``
    (see :ref:`developer-viewhelper`). Other methods are answered with HTTP
    405. If TYPO3 is
    installed in a subdirectory, the URL starts with it, for example
    ``/cms/?uppload=1``. The path of the URL is not evaluated otherwise.

New upload token
    :http:`GET /?uppload=token` answers with a new token for the current
    frontend user (never cached):

    ..  code-block:: json

        {
            "jsonrpc": "2.0",
            "status": "ok",
            "token": "1797369747.a89fa557b61c918433bb383a79a555da3579d6e6"
        }

    If a login is required and nobody is logged in, the answer is HTTP 403
    with ``messageKey`` ``authentication``; a logged-in user who is not member
    of a group of :confval:`frontend_user_groups <uppload-frontend-user-groups>`
    gets HTTP 403 with ``authorization``; other methods get HTTP 405. The
    JavaScript requests a new token only if an upload is rejected with
    ``invalid_request_token`` and then repeats the upload once. Other websites
    can not read the response (same-origin policy).

Successful response
    ..  code-block:: json

        {
            "jsonrpc": "2.0",
            "status": "ok",
            "url": "https://www.example.com/fileadmin/form_uploads/3f9c0e5b7a2d4c1e8f6a9b0c2d4e6f8a.png"
        }

    The URL is absolute (scheme and host of the request), so it can be used
    in mails. The upload dialog writes it into the hidden form field.

Error response
    ..  code-block:: json

        {
            "jsonrpc": "2.0",
            "error": {
                "message": "File extension is not allowed.",
                "messageKey": "invalid_file_extension",
                "messageArguments": {
                    "filename": "image.gif"
                },
                "code": 8599316582
            },
            "id": ""
        }

    ..  list-table::
        :header-rows: 1

        *   -   ``messageKey``
            -   HTTP status
            -   Reason
        *   -   ``invalid_request_token``
            -   403
            -   Upload token missing, invalid, expired or issued for another
                frontend user
        *   -   ``rate_limit_exceeded``
            -   429
            -   More uploads than ``rate_limit`` allows; the header
                ``Retry-After`` contains the seconds until the next upload is
                allowed
        *   -   ``authentication``
            -   403
            -   No frontend user logged in, but login is required
        *   -   ``authorization``
            -   403
            -   Frontend user is not member of a group of
                :confval:`frontend_user_groups <uppload-frontend-user-groups>`
        *   -   ``invalid_argument``
            -   400 / 405
            -   No file, PHP upload error, wrong HTTP method
        *   -   ``invalid_file_extension``
            -   415
            -   File extension not allowed
        *   -   ``invalid_mime_type``
            -   415
            -   MIME type does not match the file extension
        *   -   ``invalid_file_size``
            -   413
            -   File larger than ``max_file_size`` or the PHP / TYPO3 upload
                limits
        *   -   ``invalid_image_dimensions``
            -   422
            -   Image wider or higher than ``max_image_width`` /
                ``max_image_height``, or its dimensions can not be read
        *   -   ``invalid_configuration``
            -   500
            -   Invalid extension configuration, for example an allowed file
                extension without known MIME types, or the PHP extension GD
                is missing for :confval:`reencode_images <uppload-reencode-images>`
        *   -   ``invalid_upload_directory``
            -   500
            -   Storage missing, not local or not writable; upload
                folder can not be created; file could not be added
        *   -   ``internal_error``
            -   500
            -   Unexpected error; details are only written to the TYPO3 log

The file name sent by the browser is reduced to the characters ``a-z``,
``A-Z``, ``0-9``, ``_`` and ``.`` (without leading dots) and used to check the
file extension. Raster images are re-encoded with GD
(:php:`EHAERER\Uppload\Service\ImageReencoder`, setting
:confval:`reencode_images <uppload-reencode-images>`) into a new temporary
file after all checks. The file is stored with a random name (32 hexadecimal
characters and the extension, :confval:`random_file_name
<uppload-random-file-name>`) or, if that setting is disabled, with this
name. The validated file is added to the upload folder with the file
abstraction layer (:php:`ResourceStorage::addFile()`): it is indexed in
``sys_file`` (with metadata such as width and height), and the FAL events
:php:`BeforeFileAddedEvent` and :php:`AfterFileAddedEvent` (and
:php:`AfterFolderAddedEvent` for the random folder of
:confval:`obscure_dir <uppload-obscure-dir>`) are dispatched, for example for
image optimisation. If a file with the same name exists, a number is appended,
for example ``image_01.png`` (only with the original file names).

..  _developer-session:

Session data
============

If :confval:`save_session <uppload-save-session>` is enabled, the middleware
stores the URLs of the uploaded images (same value as in the response) in the
frontend user session, key ``uppload_files`` (the last 50 entries).

Errors are never stored in the session: rejected requests (for example without
upload token) must not create a frontend session.

The class :php:`EHAERER\Uppload\Session\UploadSession` reads and changes
this list (constants ``KEY_FILES``, ``MAX_ENTRIES``).

..  _developer-events:

Powermail event listeners
=========================

:php:`EHAERER\Uppload\EventListener\ValidateImageUploadFields`
    Listens to :php:`In2code\Powermail\Events\CustomValidatorEvent`. Checks
    every non-empty field of the type ``imageUpload`` against the session list
    ``uppload_files`` and adds the validation error
    ``uppload_invalid_file``.

:php:`EHAERER\Uppload\EventListener\CleanupUploadSession`
    Listens to
    :php:`In2code\Powermail\Events\FormControllerCreateActionAfterSubmitViewEvent`.
    Removes the submitted URLs from ``uppload_files`` after a successful
    submit.

:php:`EHAERER\Uppload\EventListener\ProtectedUploadDelivery`
    Listens to the core event
    :php:`TYPO3\CMS\Core\Resource\Event\ModifyFileDumpEvent` (signed links
    ``eID=dumpFile`` of storages that are not public). Streams files of the
    upload folder with additional security headers (see
    :ref:`administration-protected-storage`).

:php:`EHAERER\Uppload\EventListener\TrackSubmittedUploads`
    Listens to the same event. Marks the uploads of the submitted form as
    submitted in ``tx_uppload_upload``, with the uid of the mail if Powermail
    stored it.

..  _developer-viewhelper:

Services
========

All classes with dependencies are services (constructor injection, see
:file:`Configuration/Services.yaml`) and can be injected into own classes:

:php:`EHAERER\Uppload\Utility\ExtensionSettings`
    Extension settings with defaults, for example ``getMaxFileSize()`` (bytes)
    and ``isUploadAllowedForCurrentUser()``.

:php:`EHAERER\Uppload\Security\UploadToken`
    ``create($frontendUserId)`` and ``isValid($token, $frontendUserId)`` of the
    upload token.

:php:`EHAERER\Uppload\Utility\FileValidation`
    File extension and MIME type checks of the upload endpoint.

:php:`EHAERER\Uppload\Utility\UploadFolder`
    ``get($combinedIdentifier, $create)`` resolves the upload folder.

:php:`EHAERER\Uppload\Service\UploadService`
    ``upload($uploadRequest)`` checks and stores an upload and returns its URL,
    ``createToken($uploadRequest)`` creates an upload token. Problems are
    reported with exceptions of :php:`EHAERER\Uppload\Exception`. The request
    data is passed as :php:`EHAERER\Uppload\Service\UploadRequest`
    (``UploadRequest::fromServerRequest($request)``).

:php:`EHAERER\Uppload\Session\UploadSession`
    Reads and changes the session data (see :ref:`developer-session`).

:php:`EHAERER\Uppload\Domain\Repository\UploadRepository`
    Tracked uploads (table ``tx_uppload_upload``) for the cleanup command.

The middleware :php:`EHAERER\Uppload\Middleware\Upload` only routes the
requests to the service and creates the JSON responses.

Cleanup command
===============

The console command ``uppload:cleanup``
(:php:`EHAERER\Uppload\Command\CleanupCommand`, see
:ref:`administration-cleanup`) works with the table ``tx_uppload_upload``
(:php:`EHAERER\Uppload\Domain\Repository\UploadRepository`). Its fields are
generated from the TCA (:file:`Configuration/TCA/tx_uppload_upload.php`),
:file:`ext_tables.sql` only adds the indexes. The records are stored on the
root level (pid 0) and are hidden and read-only in the backend.

..  list-table::
    :header-rows: 1
    :widths: 20 80

    *   -   Field
        -   Content
    *   -   ``crdate``
        -   Time of the upload
    *   -   ``file``
        -   Uid of the ``sys_file`` record
    *   -   ``folder``
        -   Combined identifier of the upload folder, for example
            ``1:/form_uploads/``; files moved out of it are never deleted
    *   -   ``url``, ``url_hash``
        -   URL returned to the upload dialog (value of the form field) and
            its SHA1 hash
    *   -   ``submitted``
        -   Time of the form submit, ``0`` = never submitted
    *   -   ``mail``
        -   Uid of the stored Powermail mail, ``0`` = not stored

For the option ``--untracked`` it uses the service
:php:`EHAERER\Uppload\Service\OrphanedUploadFinder`. It collects the values of
all answers of not deleted mails (table ``tx_powermail_domain_model_answer``)
that contain the URL path of the upload folder, for example
``/fileadmin/form_uploads/``, and maps them to paths inside the folder. Host,
query string and a subdirectory in front of the folder path are ignored, so
URLs stored before a domain change still match. Files are deleted via FAL.

ViewHelpers
===========

``uppload:uploadAllowed``
    Returns whether the current visitor may upload images. The partial uses it
    to decide whether the upload widget or the login hint is shown.

``uppload:uploadLimits``
    Returns the limits of the extension settings for the upload dialog:
    ``maxFileSize`` (bytes), ``maxWidth`` and ``maxHeight`` (pixels), ``0``
    means no limit; ``mimeTypes`` (comma-separated image types of the allowed
    file extensions that browsers can read) and ``outputMimeType`` (format the
    dialog converts images to before the upload, empty if no suitable file
    extension is allowed).

``uppload:uploadToken``
    Returns a signed upload token for the current frontend user (valid for 24
    hours). The partial passes it to the JavaScript in the attribute
    ``data-token``; the JavaScript sends it in the header ``X-Uppload-Token``.

``uppload:uploadUrl``
    Returns the URL of the upload endpoint, including the subdirectory of the
    TYPO3 installation, for example ``/?uppload=1`` or ``/cms/?uppload=1``. The
    partial passes it to the JavaScript in the attribute ``data-endpoint``.

..  code-block:: html

    {namespace uppload=EHAERER\Uppload\ViewHelpers}

    <f:if condition="{uppload:uploadAllowed()}">
        <f:then>
            <div class="powermail_uppload" data-endpoint="{uppload:uploadUrl()}">
                Upload widget
            </div>
        </f:then>
        <f:else>Login hint</f:else>
    </f:if>

If you override the partial, keep the attributes ``data-endpoint`` and
``data-token``. Without ``data-token`` every first upload needs an additional
request for a token. Without
``data-endpoint`` the JavaScript falls back to ``/?uppload=1``, which only
works if TYPO3 is installed in the document root.

..  _developer-javascript:

JavaScript and CSS
==================

The sources are in :file:`Resources/Private/JavaScript/`,
:file:`Resources/Private/I18n/` and :file:`Resources/Private/Stylesheet/`. They
are built with webpack into :file:`Resources/Public/Uppload/`. The built files
are part of the repository.

..  code-block:: bash

    npm install
    npm run build

:file:`Resources/Private/JavaScript/uploader.js` contains the uploader for the
middleware. It maps the ``messageKey`` of error responses to the translation
key ``errors.uppload_<messageKey>``. Unknown keys are shown as the generic
upload error; the message text of the server is never shown. New error keys
must be added to ``SERVER_ERROR_KEYS`` and to all language files in
:file:`Resources/Private/I18n/`.

uppload re-encodes the image before the upload (the effects create PNG, the
compression creates the format of ``data-output-mime-type``: JPEG, WebP or
PNG, images with transparency stay PNG unless the format is WebP) but keeps
the original file name. The uploader therefore sends the file with an
extension matching its content type (``getUploadFileName()``, for example
``photo.png`` with JPEG content as ``photo.jpg``), so that the MIME check of
the middleware passes.

The file types offered in the upload dialog (option ``mimeTypes`` of the
``Local`` service) come from ``data-mime-types``, see
:confval:`file_extensions <uppload-file-extensions>`. The default list in
:file:`simple.js` is only used if the attribute is missing.

..  _developer-javascript-languages:

Add a language to the upload dialog
-----------------------------------

#.  Copy :file:`Resources/Private/I18n/en_master.js` and translate it.
#.  Import the new language object in
    :file:`Resources/Private/JavaScript/simple.js` and add it to
    ``LANGUAGES`` with its language code, for example ``fr``.
#.  Run ``npm run build``.
#.  Add the language file :file:`fr.locallang.xlf` with the label
    ``dialog_language`` and the target ``fr``. The partial passes this value
    to the upload dialog (``data-lang``); unknown values fall back to
    English.

..  _developer-tests:

Tests
=====

Unit tests (:file:`Tests/Unit/`) cover the file validation, the path helpers
and the upload token. Functional tests (:file:`Tests/Functional/`) send
requests to the upload middleware with the real dependency injection
container, a database and the FAL storage :file:`fileadmin/`.

..  code-block:: bash

    composer ci:tests:unit
    composer ci:tests:functional

For manual tests in the frontend, the DDEV command ``ddev setup-test-site``
sets up a local TYPO3 installation with a login form and a Powermail form
with an image upload field (see :file:`CONTRIBUTING.md` in the repository).

``composer ci`` runs all PHP checks and tests: :file:`composer.json`
normalization, PHP lint, the TYPO3 coding guidelines (php-cs-fixer), Rector,
Fractor, PHPStan (level 8) and the tests. The GitHub Actions workflow
:file:`.github/workflows/ci.yml` runs them with PHP 8.2, 8.3 and 8.4, checks
that the committed JavaScript build matches the sources and renders the
documentation.
