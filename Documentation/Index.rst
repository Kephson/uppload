..  _start:

==================================
Uppload image upload for Powermail
==================================

:Extension key:
    uppload

:Package name:
    ehaerer/uppload

:Version:
    |release|

:Language:
    en

:Author:
    Ephraim Härer

:License:
    This document is published under the
    `Creative Commons BY 4.0 <https://creativecommons.org/licenses/by/4.0/>`__
    license.

:Rendered:
    |today|

----

Adds an image upload field to Powermail forms. Visitors select an image, crop
and rotate it in the browser with the `uppload <https://uppload.js.org>`__
JavaScript library and upload it to TYPO3. The URL of the uploaded image is
submitted with the form.

----

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :class: pb-4
    :card-height: 100

    ..  card:: :ref:`Introduction <introduction>`

        What the extension does, requirements and how an upload works.

    ..  card:: :ref:`Installation <installation>`

        Install the extension, include the site set and create the upload
        folder.

    ..  card:: :ref:`Configuration <configuration>`

        Extension settings, TypoScript and languages of the upload dialog.

    ..  card:: :ref:`For editors <editor>`

        Add an image upload field to a Powermail form.

    ..  card:: :ref:`Administration <administration>`

        Security notes: frontend login, submit check and the public upload
        folder.

    ..  card:: :ref:`For developers <developer>`

        Upload endpoint, error responses, events and the JavaScript build.

    ..  card:: :ref:`Known problems <known-problems>`

        Current limitations and where to report issues.

..  toctree::
    :maxdepth: 2
    :titlesonly:
    :hidden:

    Introduction/Index
    Installation/Index
    Configuration/Index
    Editor/Index
    Administration/Index
    Developer/Index
    KnownProblems/Index
