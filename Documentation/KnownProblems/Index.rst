..  _known-problems:

==============
Known problems
==============

*   The upload URL ``/?uppload=1`` is fixed in the JavaScript. Installations
    of TYPO3 in a subdirectory (for example ``https://example.com/cms/``) do
    not work yet.
*   Uploaded files are stored in the public upload folder before the MIME
    type is checked. Files that fail the check are deleted immediately.
*   The file size and the image dimensions are only checked in the browser.
    On the server, only the PHP and TYPO3 upload limits apply.
*   Uploaded images that are never submitted with a form are not deleted.
*   The upload dialog is only available in English and German.

Report problems and feature requests in the
`issue tracker on GitHub <https://github.com/Kephson/uppload/issues>`__.
Please include the TYPO3, Powermail and PHP version and the steps to reproduce
the problem.
