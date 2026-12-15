..  _configuration:

=============
Configuration
=============

..  _configuration-extension:

Extension settings
==================

The settings are made in
:guilabel:`Admin Tools > Settings > Extension Configuration > uppload`. They
apply to all sites of the installation.

..  confval-menu::
    :name: uppload-settings
    :display: table
    :type:
    :default:

..  confval:: frontend_user_required
    :name: uppload-frontend-user-required
    :type: boolean
    :default: 1

    Only logged-in frontend users may upload images. Uploads of visitors who
    are not logged in are rejected (HTTP 403), and the form shows a login hint
    instead of the upload button.

    Disable it only if anonymous visitors must be able to upload images. Then
    anyone can store files in the public upload folder, see
    :ref:`administration-security`.

..  confval:: frontend_user_groups
    :name: uppload-frontend-user-groups
    :type: string
    :default: (empty)

    Comma-separated uids of frontend user groups, for example ``3,5``. If set,
    only logged-in members of one of these groups may upload images, also if
    :confval:`frontend_user_required <uppload-frontend-user-required>` is
    disabled. Other logged-in users get HTTP 403 and see the hint "You are not
    allowed to upload images." instead of the upload button.

    Empty: every logged-in frontend user may upload (in installations with
    several sites or a public registration, these are all users of all
    sites).

..  confval:: upload_path
    :name: uppload-upload-path
    :type: string
    :default: 1:form_uploads

    Target folder as combined identifier ``<storage uid>:<folder>``, for
    example ``1:form_uploads`` or ``1:uploads/forms``. The storage must be a
    local and writable storage. The default is the folder :file:`form_uploads` in the
    storage with the uid 1, usually :file:`fileadmin/form_uploads/`.

    In a storage that is not public ("Is publicly available" disabled), the
    images are not delivered by the web server: TYPO3 creates a signed link
    for every image, see :ref:`administration-protected-storage`.

    If the folder does not exist, it is created with the first upload,
    including missing parent folders.

..  confval:: save_session
    :name: uppload-save-session
    :type: boolean
    :default: 1

    Store the URLs of uploaded images in the frontend user session.

    The setting is required for the check on form submit: the value of an
    image upload field must be the URL of an image uploaded in the same
    session. If the setting is disabled, the check is skipped and any URL can
    be submitted.

..  confval:: file_extensions
    :name: uppload-file-extensions
    :type: string
    :default: jpg,png,jpeg

    Comma-separated list of allowed file extensions. Files with other
    extensions are rejected. Always rejected, even if listed here, are

    *   file extensions TYPO3 forbids in general (for example ``php``),
    *   file types in which browsers can execute scripts: ``svg``, ``svgz``,
        ``html``, ``htm``, ``xhtml``, ``xht``, ``shtml``, ``mht``, ``mhtml``,
        ``xml``, ``xsl``, ``xslt``, ``js`` and ``mjs``.

    With :confval:`check_mime <uppload-check-mime>` enabled, every extension
    needs a list of allowed MIME types in
    :php:`EHAERER\Uppload\Statics\MimeTypes::$mimeTypes`. Uploads of files
    with an extension without such a list are rejected, and the error is
    written to the TYPO3 log. Image extensions like ``jpg``, ``png``, ``gif``
    and ``webp`` are included.

    The upload dialog offers the image types of these extensions that browsers
    can read (JPEG, PNG, GIF, WebP and BMP). Before the upload it converts the
    image to the first allowed format of JPEG (``jpg``, ``jpeg`` or ``jpe``),
    WebP and PNG. With JPEG, images with transparency are uploaded as PNG, so
    allow ``png`` as well (the default does). If none of these formats is
    allowed, all uploads are rejected.

..  confval:: check_mime
    :name: uppload-check-mime
    :type: boolean
    :default: 1

    Check that the MIME type of the uploaded file matches its file extension,
    before the file is stored. Files that do not match are rejected. Files
    with an extension without known MIME types are always rejected. Keep it
    enabled.

..  confval:: reencode_images
    :name: uppload-reencode-images
    :type: boolean
    :default: 1

    Re-encode JPEG, PNG, GIF, WebP and BMP images with the PHP extension GD
    after all checks and before they are stored. Only the pixels are kept:
    metadata (EXIF data like the GPS position and the camera, comments) and
    data hidden in or appended to the file are removed. The EXIF orientation
    of photos is applied first (requires the PHP extension ``exif``), so they
    keep their orientation. Animated GIFs keep only their first frame.

    The upload dialog already re-encodes images in the browser, but files can
    also be sent to the upload endpoint directly. Keep it enabled. If GD
    (or its support for an image type) is missing, uploads of this type are
    rejected with ``invalid_configuration``.

..  confval:: random_file_name
    :name: uppload-random-file-name
    :type: boolean
    :default: 1

    Store every image with a random file name of 32 hexadecimal characters
    and its file extension, for example
    :file:`fileadmin/form_uploads/3f9c0e5b7a2d4c1e8f6a9b0c2d4e6f8a.png`. The
    upload folder is public: random names make sure that the URLs of uploaded
    images (often personal data) can not be guessed. Keep it enabled.

    If disabled, the file name sent by the browser is kept (reduced to the
    characters ``a-z``, ``A-Z``, ``0-9``, ``_`` and ``.``, without leading
    dots); an existing name gets a number appended, for example
    ``image_01.png``. Such URLs are easy to guess.

..  confval:: obscure_dir
    :name: uppload-obscure-dir
    :type: boolean
    :default: 0

    Store every image in its own subfolder with a random name of 20
    characters, for example
    :file:`fileadmin/form_uploads/Nhok4I8Be3FVZj4lpcKa/image.png`. Not needed
    with :confval:`random_file_name <uppload-random-file-name>`; it makes the
    URLs hard to guess if the original file names are kept.

..  confval:: max_file_size
    :name: uppload-max-file-size
    :type: integer
    :default: 10240

    Maximum file size in kilobytes. The upload dialog rejects larger files
    before the upload, the server rejects them as well (HTTP 413). ``0``
    disables the own limit.

    The PHP settings ``upload_max_filesize`` and ``post_max_size`` and
    :php:`$GLOBALS['TYPO3_CONF_VARS']['BE']['maxFileSize']` always apply in
    addition.

..  confval:: max_image_width
    :name: uppload-max-image-width
    :type: integer
    :default: 2000

    Maximum image width in pixels. The upload dialog scales wider images down
    before the upload; the server rejects wider images (HTTP 422). ``0`` means
    no limit.

..  confval:: max_image_height
    :name: uppload-max-image-height
    :type: integer
    :default: 2000

    Maximum image height in pixels, see
    :confval:`max_image_width <uppload-max-image-width>`. ``0`` means no
    limit.

..  confval:: rate_limit
    :name: uppload-rate-limit
    :type: integer
    :default: 60

    Maximum number of upload requests per hour and frontend user; for visitors
    who are not logged in per IP address. Further requests are rejected (HTTP
    429) until the limit allows new uploads again. Every upload with a valid
    upload token counts, also failed ones. ``0`` means no limit.

    The limits are stored in the cache ``uppload_ratelimiter``.

..  _configuration-typoscript:

TypoScript
==========

The site set and the static template add one partial root path to Powermail:

..  code-block:: typoscript
    :caption: EXT:uppload/Configuration/TypoScript/setup.typoscript

    plugin.tx_powermail {
      view {
        partialRootPaths {
          143 = EXT:uppload/Resources/Private/Partials/Powermail/
        }
      }
    }

To change the markup of the field, copy the partial
:file:`EXT:uppload/Resources/Private/Partials/Powermail/Form/Field/ImageUpload.html`
to your site package and add its partial path with a higher key, for example
``200``.

The partial passes the limits of the extension settings to the upload dialog
(``data-max-file-size``, ``data-maxwidth``, ``data-maxheight``) and the image
types of :confval:`file_extensions <uppload-file-extensions>`
(``data-mime-types``, ``data-output-mime-type``), read with the ViewHelper
``uppload:uploadLimits``. Keep these attributes if you override the partial;
the server checks limits and file types in any case.

..  _configuration-tsconfig:

Page TSconfig
=============

The field type is added to the Powermail field types with page TSconfig. It is
loaded automatically for all pages:

..  code-block:: typoscript
    :caption: EXT:uppload/Configuration/TsConfig/Page/Page.tsconfig

    tx_powermail.flexForm.type.addFieldOptions.imageUpload = LLL:EXT:uppload/Resources/Private/Language/locallang.xlf:image_upload_field.title
    tx_powermail.flexForm.type.addFieldOptions.imageUpload.dataType = 0
    tx_powermail.flexForm.type.addFieldOptions.imageUpload.export = 1

To hide the field type on some pages, remove the option in the page TSconfig
of these pages:

..  code-block:: typoscript

    tx_powermail.flexForm.type.addFieldOptions.imageUpload >

..  _configuration-languages:

Languages
=========

The texts of the upload dialog are part of the JavaScript file, which contains
English and German. The language is selected by the language of the site:

*   German site languages (``de``, ``de-AT``, ``de-CH``, …) show the German
    texts,
*   all other languages show the English texts.

The labels of the field (button, login hint, alternative text of the preview
image) and the validation message on form submit are translated with language
files and can be overridden with
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['locallangXMLOverride']`
(:php:`$GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']` since
TYPO3 14):

*   :file:`EXT:uppload/Resources/Private/Language/locallang.xlf`
*   :file:`EXT:uppload/Resources/Private/Language/Overrides/powermail_locallang.xlf`
    (label ``validationerror_uppload_invalid_file``, added to the Powermail
    language file)

Further languages of the upload dialog need a new JavaScript build, see
:ref:`developer-javascript-languages`.
