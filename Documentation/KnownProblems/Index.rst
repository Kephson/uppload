..  _known-problems:

==============
Known problems
==============

*   Uploaded images that are never submitted with a form are only deleted by
    the console command ``uppload:cleanup`` (see :ref:`administration-cleanup`).
    It can not tell images of forms that do not store mails in the database
    apart from unused uploads.
*   The upload token and the login check are rendered with the form. If the
    form is cached (Powermail setting ``enableCaching``), the token expires
    after 24 hours and is shared by all visitors of the cached page. Keep
    caching of Powermail forms disabled (default).
*   The upload dialog is only available in English and German.

Report problems and feature requests in the
`issue tracker on GitHub <https://github.com/Kephson/uppload/issues>`__.
Please include the TYPO3, Powermail and PHP version and the steps to reproduce
the problem.
