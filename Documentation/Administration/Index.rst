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
intentional: without login, anyone can store files in the public upload folder
by sending requests to :http:`POST /?uppload=1`, even without using the form.

Only disable the setting if anonymous uploads are really needed. Then

*   enable :confval:`obscure_dir <uppload-obscure-dir>`, so that the URLs of
    uploaded images are hard to guess,
*   monitor the size of the upload folder,
*   consider a rate limit for :http:`POST /?uppload=1` on the web server.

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

The extension does not delete uploaded images:

*   images of forms that were never submitted stay in the upload folder,
*   images stay when mails are deleted in the Powermail module.

Delete old files in the upload folder regularly, for example with a cron job,
according to your data retention rules.

The uploaded files are not indexed in the TYPO3 file abstraction layer (FAL)
when they are uploaded. They are indexed when an editor opens the folder in
the file list module.
