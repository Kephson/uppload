..  _editor:

===========
For editors
===========

..  _editor-add-field:

Add an image upload field
=========================

#.  Open the Powermail form record in the list module.
#.  Add a new field to a page of the form.
#.  Select the type :guilabel:`Image upload`.
#.  Enter a title and a marker, like for every other Powermail field.
#.  Save the form.

Below the field type, the backend shows a hint about the frontend login:

..  important::

    By default only **logged-in frontend users** can upload images. Place
    the form on an access-restricted page, or ask an administrator to change
    the extension setting. Visitors who are not logged in see a login hint
    instead of the upload button.

..  _editor-frontend:

What visitors see
=================

*   A placeholder image and the button :guilabel:`Select picture`.
*   The button opens the upload dialog. The visitor selects an image, can crop
    and rotate it and uploads it.
*   After the upload, the image replaces the placeholder.

If the upload fails, the dialog shows an error message, for example "This file
type is not allowed".

If a form is submitted with an image that was not uploaded in the same
browser session, the form shows the error "Please upload the image again."
at the field.

..  _editor-mails:

Image URLs in mails and in the mail list
========================================

Powermail stores the **URL** of the uploaded image as the value of the field,
for example
``https://www.example.com/fileadmin/form_uploads/3f9c0e5b7a2d4c1e8f6a9b0c2d4e6f8a.png``.
The URL contains the domain of the website the form was sent from, so it can
be opened from the mails, the Powermail backend module and exports. The image
itself is not attached to the mails.

The upload dialog stores edited images as JPEG, images with transparent areas
as PNG. The file extension of the URL can therefore differ from the selected
file, for example ``photo.jpg`` for a selected ``photo.png``.

..  note::

    Uploaded images stay in the upload folder. They are not deleted when a
    mail is deleted in the Powermail module. An administrator can delete
    images that no stored mail refers to with a regular cleanup task.
