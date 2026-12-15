..  _introduction:

============
Introduction
============

..  _what-it-does:

What does it do?
================

The extension adds the field type :guilabel:`Image upload` to
`Powermail <https://extensions.typo3.org/extension/powermail>`__. In the
frontend the field shows a preview image and a button. The button opens the
upload dialog of the `uppload <https://uppload.js.org>`__ JavaScript library
(version 2.7), where the visitor can

*   select a PNG or JPEG image from the device,
*   crop and rotate the image,
*   upload the result to TYPO3.

The image is stored in a folder of a file storage (default:
:file:`fileadmin/form_uploads/`). Powermail stores the URL of the image as the
value of the field and sends it with the mails. In a storage that is not
public, the image is only reachable with a signed link that TYPO3 creates.

..  _how-it-works:

How does an upload work?
========================

#.  The visitor selects and edits an image in the upload dialog.
#.  The browser sends the image to TYPO3 (:http:`POST /?uppload=1`). A PSR-15
    middleware of the extension checks the request (frontend login, file
    extension, MIME type) and stores the file in the upload folder.
#.  The middleware answers with the URL of the image. The dialog shows the
    image as preview and writes the URL into a hidden form field.
#.  When the form is submitted, the extension checks that the URL belongs to
    an image uploaded in the same session. Other values are rejected with a
    validation error.

..  _requirements:

Requirements
============

*   TYPO3 13.4 LTS
*   PHP 8.2 or higher with the extension ``fileinfo``, and ``gd`` (and
    ``exif``) for :confval:`reencode_images <uppload-reencode-images>`
*   Powermail 13
*   A local and writable file storage (for example :file:`fileadmin/`) for the
    uploaded images

..  _features:

Features
========

*   Field type :guilabel:`Image upload` for Powermail forms
*   Crop and rotate images in the browser before the upload
*   Uploads only for logged-in frontend users by default
*   Check of file extension and MIME type on the server
*   Check on form submit that the image was uploaded in the same session
*   Upload dialog in English and German, selected by the site language
*   Site set and static TypoScript template
