..  _administration:

==============
Administration
==============

..  _administration-security:

Security
========

Image uploads store files of website visitors on the web server. Keep the
following in mind.

Frontend login
--------------

By default only logged-in frontend users can upload images
(:confval:`frontend_user_required <uppload-frontend-user-required>`). This is
intentional: without login, every visitor of the form can store files in the
public upload folder.

With a login, every frontend user of the installation may upload, in
installations with several sites or a public registration also users who
should not. Restrict uploads to frontend user groups with
:confval:`frontend_user_groups <uppload-frontend-user-groups>`.

Only disable the setting if anonymous uploads are really needed. Then

*   keep :confval:`random_file_name <uppload-random-file-name>` enabled, so
    that the URLs of uploaded images can not be guessed,
*   keep the :confval:`rate_limit <uppload-rate-limit>` low,
*   monitor the size of the upload folder.

Upload token and rate limit
---------------------------

Uploads are only accepted with a signed token that is rendered into the form.
The token is bound to the frontend user (or to "not logged in") and is valid
for 24 hours. This blocks uploads from other websites in the name of a
logged-in user (cross-site request forgery).

The token is no protection against scripts or bots: any client can load the
form or request a token for its own session from ``?uppload=token``. Uploads
are limited by the login requirement
(:confval:`frontend_user_required <uppload-frontend-user-required>`,
:confval:`frontend_user_groups <uppload-frontend-user-groups>`) and the rate
limit. With anonymous uploads, the rate limit per IP address is the only
limit.

If the token from the form is rejected (expired, or the form was cached for
another frontend user), the upload dialog requests a new token for the current
visitor and repeats the upload once. Cached forms and forms that stay open for
longer than 24 hours therefore keep working.

The number of upload requests per hour is limited by
:confval:`rate_limit <uppload-rate-limit>`: per frontend user, or per IP
address for visitors who are not logged in. Further requests are rejected
until the limit allows new uploads again.

Public upload folder
--------------------

Uploaded images are stored in a public folder and can be opened by anyone who
knows the URL. Do not use the field for images that must stay private.

The file extension and the MIME type
(:confval:`check_mime <uppload-check-mime>`) are checked while the file is
still in the temporary upload location of PHP. Only files that pass the checks
are moved into the public upload folder. Only allow image file extensions in
:confval:`file_extensions <uppload-file-extensions>`.

SVG, HTML, XML and JavaScript files are always rejected, even if their
extensions are configured: browsers execute scripts in these files when they
are opened from the public upload folder (cross-site scripting). The upload
dialog never creates such files.

Images are re-encoded on the server
(:confval:`reencode_images <uppload-reencode-images>`): metadata like the GPS
position of a photo and data hidden in the file (for example an HTML document
appended to a valid image) are removed before the file is stored.

..  _administration-web-server:

Web server headers for the upload folder
----------------------------------------

Deliver the files of the upload folder with headers that prevent browsers from
running content in them, as a second line of defence:

*   ``X-Content-Type-Options: nosniff``: browsers use the content type of the
    response and do not guess it from the content.
*   A restrictive ``Content-Security-Policy`` with ``sandbox``.

On Apache, TYPO3 creates :file:`fileadmin/.htaccess` with such a
``Content-Security-Policy`` (check "Folder structure" in
:guilabel:`Admin Tools > Environment` if it is missing). Add ``nosniff``
there or in the virtual host. On nginx, add the headers yourself, for example:

..  code-block:: nginx

    location ^~ /fileadmin/form_uploads/ {
        add_header X-Content-Type-Options "nosniff" always;
        add_header Content-Security-Policy "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox" always;
    }

Adjust the path to :confval:`upload_path <uppload-upload-path>`.

Check on form submit
--------------------

The URL of an uploaded image is written into a hidden form field. On form
submit, the extension checks that the value is the URL of an image uploaded in
the same session. Other values, for example URLs of external images or of
images of other users, are rejected with the validation error "Please upload
the image again.". After a successful submit, the URL is removed from the
session and can not be submitted again.

The check needs the setting :confval:`save_session <uppload-save-session>`.
For visitors who are not logged in, the session is bound to the session cookie
of TYPO3.

..  _administration-cleanup:

Uploaded files
==============

Uploaded images are not deleted automatically:

*   images of forms that were never submitted stay in the upload folder,
*   images stay when mails are deleted in the Powermail module.

The console command ``uppload:cleanup`` deletes files in the upload folder
that are not referenced by a stored Powermail mail:

..  code-block:: bash

    # list the files that would be deleted
    vendor/bin/typo3 uppload:cleanup --dry-run

    # delete unreferenced files older than 7 days
    vendor/bin/typo3 uppload:cleanup --min-age=7

A file is referenced if an answer of a mail that is not deleted contains its
URL. Answers of hidden mails (for example double opt-in not confirmed yet)
count as well. The command

*   only deletes files older than ``--min-age`` days (default ``2``), so images
    of forms that are filled in at the moment are kept,
*   deletes empty subfolders (for example random folders of
    :confval:`obscure_dir <uppload-obscure-dir>`),
*   never touches hidden files and folders like ``.htaccess`` and the folders
    ``_processed_`` and ``_temp_``,
*   does nothing if the upload folder does not exist.

Run it regularly with the scheduler task "Execute console commands" or a cron
job.

..  warning::

    Only use the command if Powermail stores the mails in the database (form
    setting "Store mails in database", TypoScript
    ``plugin.tx_powermail.settings.setup.db.enable = 1``). If a form only
    sends mails, its images are not referenced anywhere and are deleted; the
    links in the sent mails then lead nowhere. The upload folder is shared by
    all forms. Check the result with ``--dry-run`` first.

Uploaded files are indexed in the TYPO3 file abstraction layer (FAL) and are
listed with their metadata in the file list module. The cleanup command
deletes files via FAL as well, so their index records are removed too.
