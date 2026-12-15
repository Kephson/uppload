..  _installation:

============
Installation
============

..  _installation-composer:

Install the extension
=====================

Install the extension with Composer (recommended):

..  code-block:: bash

    composer require ehaerer/uppload
    vendor/bin/typo3 extension:setup

``extension:setup`` creates the database table of the extension (or use
:guilabel:`Admin Tools > Maintenance > Analyze Database Structure`). Run it
after updates of the extension as well.

In a legacy installation without Composer, download the extension from the
`TYPO3 Extension Repository <https://extensions.typo3.org/extension/uppload>`__
and activate it in :guilabel:`Admin Tools > Extensions`.

Powermail is installed as a dependency. Set up Powermail as described in the
`Powermail documentation <https://docs.typo3.org/p/in2code/powermail/main/en-us/>`__.

..  _installation-typoscript:

Include the TypoScript
======================

The extension adds a Fluid partial path to the Powermail TypoScript. Include it
in one of two ways:

Site set (recommended)
    Add the site set :guilabel:`Uppload image upload for Powermail`
    (``ehaerer/uppload``) to the site configuration in
    :guilabel:`Site Management > Sites`, or add it to the
    :file:`config/sites/<identifier>/config.yaml`:

    ..  code-block:: yaml
        :caption: config/sites/my-site/config.yaml

        dependencies:
          - in2code/powermail-main
          - ehaerer/uppload

    Add the set after the Powermail set, so that its TypoScript is loaded
    after the Powermail TypoScript.

Static template
    In sites without site sets, include the static template
    :guilabel:`Uppload image upload for Powermail` in the TypoScript record
    of the root page, after the Powermail static templates.

The new field type is added to Powermail with page TSconfig. The page TSconfig
is loaded automatically for all pages, no action is needed.

..  _installation-folder:

Check the upload folder
=======================

The images are stored in the folder :file:`form_uploads` in the storage with
the uid 1, usually :file:`fileadmin/form_uploads/`. Another folder can be
configured in the :ref:`extension settings <configuration-extension>`.

The folder is created with the first upload if it does not exist. You can also
create it in the file list module beforehand.

The storage must be **local** and **writable** (storage record option "Is
writable"), and the web server must be able to write into it. In a storage
that is not public, TYPO3 delivers the images with signed links (see
:ref:`administration-protected-storage`). Otherwise every upload fails with the message that the
upload directory is not available; the reason is written to the TYPO3 log.

..  _installation-login:

Decide about the frontend login
===============================

By default only **logged-in frontend users** can upload images. Visitors who
are not logged in see the hint "Please log in to upload an image." instead of
the upload button.

*   Put forms with an image upload field on access-restricted pages and offer
    a login form, for example with the system extension ``felogin``
    (:composer:`typo3/cms-felogin`, not installed with this extension), or
*   disable the setting :confval:`frontend_user_required <uppload-frontend-user-required>` if anonymous
    visitors must be able to upload images. Read
    :ref:`administration-security` first.
