# Changelog

All notable changes to this extension. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Documentation on [docs.typo3.org](https://docs.typo3.org/p/ehaerer/uppload/main/en-us/).

## [2.0.0] – 2026-12-15

Version for TYPO3 13.4 LTS and Powermail 13. The upload endpoint, the security checks and the field partial were
rewritten, so please read the breaking changes before updating.

### Breaking

- Requires TYPO3 13.4, PHP 8.2–8.4 and Powermail 13; TYPO3 11 is supported by the 1.x versions (branch `TYPO3_11`).
- TypoScript is no longer added automatically: add the site set `ehaerer/uppload` to the site configuration or include
  the static template "Uppload image upload for Powermail".
- Uploads require a logged-in frontend user by default (setting `frontend_user_required`). Visitors who are not logged
  in see a login hint instead of the upload button.
- Upload requests need a signed upload token (header `X-Uppload-Token`) and are rate limited. The partial renders the
  token; a new one is fetched automatically when it has expired.
- The field partial `Form/Field/ImageUpload.html` passes new data attributes to the upload dialog (`data-endpoint`,
  `data-token`, `data-max-file-size`, `data-maxwidth`, `data-maxheight`, `data-mime-types`, `data-output-mime-type`).
  Copies of the partial in site packages must be updated.
- One JavaScript bundle for all languages: `simple_de.js` and `simple_de.css` were removed, the dialog language is
  passed as `data-lang` (label `dialog_language`, replaces the label `javascript_bundle`).
- On form submit, the value of an image upload field must be a file uploaded in the same frontend session (setting
  `save_session`); other values are rejected with a validation error.
- The session key for uploaded files is now fixed (`uppload_files`); upload errors are no longer stored in the session.
- Removed: chunked uploads (Plupload), the per-user upload subdirectory, the signal slot `Signal/SaveImage` and unused
  exception classes.

### Added

- The upload folder can be in a storage that is not public: images are then only delivered via signed links of TYPO3
  (`index.php?eID=dumpFile&…&token=…`) with security headers (nosniff, CSP sandbox, noindex), for example from a
  folder outside the web root.
- Site set `ehaerer/uppload` and a static TypoScript template.
- Settings `max_file_size`, `max_image_width`, `max_image_height` and `rate_limit`, checked on the server and passed
  to the upload dialog.
- Upload token endpoint `?uppload=token` and rate limiting per frontend user or IP address (HTTP 429).
- Setting `frontend_user_groups`: restrict uploads to members of frontend user groups (HTTP 403 `authorization` and a
  hint in the form for other users).
- Uploads are tracked in the table `tx_uppload_upload` (submitted with a form, stored Powermail mail).
- Console command `uppload:cleanup` to delete uploads of forms that were never submitted, and optionally submitted
  uploads without a stored Powermail mail (`--without-mail`), all uploads older than a retention period (`--max-age`)
  and untracked files (`--untracked`).
- The upload dialog offers the image types of the setting `file_extensions` and converts images to an allowed format
  (JPEG, WebP or PNG) before the upload.
- The language of the upload dialog (English or German) follows the site language; translated error messages, login
  hint and preview alt text.
- Hint for editors below the field type "Image upload" in the Powermail form.
- Documentation for docs.typo3.org in `Documentation/`.

### Changed

- Uploaded files are added via FAL: they are indexed in `sys_file` and FAL events are dispatched. The upload folder
  (setting `upload_path`, FAL combined identifier) is created if it is missing; its storage must be public, local and
  writable.
- Uploads are validated in a temporary location before they are moved to the public upload folder.
- Errors are returned as JSON with matching HTTP status codes (400, 403, 405, 413, 415, 422, 429, 500) and shown in
  the upload dialog; internal error details are only logged.
- The upload endpoint is passed by the partial, so TYPO3 installations in a subdirectory work.
- Uploaded files get a file extension that matches the re-encoded image type.
- The form value is an absolute URL with the domain of the website (e.g. `https://www.example.com/fileadmin/...`), so
  the image can be opened from the mail; before it was a path without domain.
- Upload logic moved from the middleware into a service; constructor injection, strict types and final classes
  throughout.
- Prepared for TYPO3 14 (language overrides, middleware ordering, `composer.json` metadata).
- `typo3/cms-felogin` is suggested instead of required.

### Fixed

- `max-file-size` attribute of the upload field.
- Upload errors no longer write `undefined` into the form field.
- Wrong machine translations in the German upload dialog (e.g. "Aufspritzen" for Unsplash).
- The upload button no longer submits the form (already in 1.x since 2023-08-06).
- Accessibility: the field label belongs to the upload button (it pointed to a missing element), the button is announced
  as "<label> <button text>"; without upload widget (login required) the label has no `for` attribute.

### Security

- MIME types are detected with `finfo` only, without fallbacks to client data or shell commands; file extensions
  without known MIME types are rejected while `check_mime` is enabled.
- File types that can contain active content (SVG, HTML, XML, JavaScript) are always rejected.
- Uploads require a valid upload token and are rate limited.
- Images are re-encoded on the server by default (new setting `reencode_images`, PHP extension GD): metadata like the
  GPS position and data hidden in the file are removed, the EXIF orientation is applied.
- Uploaded files get a random file name by default (new setting `random_file_name`), so the public URLs of uploaded
  images can not be guessed. File names sent by the browser lose leading dots (dot files are blocked by web servers and
  were never removed by the cleanup).
- Rejected upload requests no longer create a frontend session (the error was stored in the session of every request,
  also without upload token and before the rate limit).

## [1.0.0] – 2023-01-28

First release for TYPO3 11.5 (branch `TYPO3_11`).

- 2023-08-06: added `type="button"` to the upload button in the Powermail field template to prevent form submitting.
- 2023-06-25: setting to disable the MIME type check; more MIME types for JPEG; changed reading of the extension
  settings.
- 2023-05-06: updated Powermail integration; added webpack to build the JavaScript files.
- 2023-01-28: initial release.
