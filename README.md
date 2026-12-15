# TYPO3 Extension `uppload`

> This TYPO3 extension brings uppload.js.org to TYPO3 to do an extended file upload in the frontend or the backend of TYPO3.
> At the moment it brings the functinality as a file upload field for Powermail.

The full documentation (installation, configuration, editors, administration, developers) is in the folder
[`Documentation/`](Documentation/Index.rst); after the first release it will be available on [docs.typo3.org][5].

## 1 Features

* Adds new upload field to use with Powermail
* Adds possibility to configure it over extension settings

## 2 Usage

### 2.1 Installation

#### Installation using Composer

The recommended way to install the extension is using [Composer][1].

Run the following command within your Composer based TYPO3 project:

```
composer require ehaerer/uppload
vendor/bin/typo3 extension:setup
```

`extension:setup` creates the database table `tx_uppload_upload` (or use "Analyze Database Structure" in the
maintenance module). Run it after updates as well.

#### Installation as extension from TYPO3 Extension Repository (TER) - not recommended

Download and install the [extension][2] with the extension manager module.

### 2.2 Minimal setup

1) Install the extension.
2) Include the TypoScript, either
   * by adding the site set **"Uppload image upload for Powermail"** (`ehaerer/uppload`) to your site configuration (recommended for TYPO3 13), or
   * by including the static template **"Uppload image upload for Powermail"** in your TypoScript template record.
3) Check the upload folder configured in the extension settings (default: `form_uploads` in the default storage `fileadmin/`, i.e. `1:form_uploads`). It is created with the first upload if it does not exist; the storage must be local and writable.
4) Add a field of type **"Image upload"** to your Powermail form.
5) **Frontend login:** by default only logged-in frontend users can upload images (see setting `frontend_user_required` below).
   Place the form on an access-restricted page with a login form (e.g. system extension `felogin`, `typo3/cms-felogin`, not installed
   with this extension) or disable the setting if anonymous visitors must be able to upload.
   Editors see this hint in the backend below the field type when they add an "Image upload" field.

## 3 Report issues

Please report issue directly in the [issue tracker in the Github repository][3].

## 4 Administration corner

### 4.1 Settings in extension configuration

Admin Tools > Settings > Extension Configuration > uppload

| Setting | Default | Description |
|---|---|---|
| `frontend_user_required` | `1` | Only logged-in frontend users may upload files. Anonymous uploads are rejected with HTTP 403 and an error message in the upload dialog. Disabling it allows anyone to upload files into a public folder – only do this if you really need anonymous uploads. |
| `frontend_user_groups` | *(empty)* | Comma-separated uids of frontend user groups. If set, only logged-in members of one of these groups may upload (also without `frontend_user_required`); other users get HTTP 403 and a hint instead of the upload button. Empty = every logged-in frontend user. |
| `upload_path` | `1:form_uploads` | Target folder as FAL combined identifier (`<storage uid>:<folder>`) in a local and writable storage. A missing folder is created with the first upload. Uploaded files are added and indexed via FAL. In a storage that is not public, images are only delivered via signed links of TYPO3 (`index.php?eID=dumpFile&…&token=…`) with security headers – keep its folder outside the web root. |
| `save_session` | `1` | Store the URLs of uploaded files in the frontend user session. Required for the submit check: on form submit, the value of an "Image upload" field must be an image uploaded in the same session, otherwise Powermail shows a validation error. After a successful submit the URLs are removed from the session. Disabling this setting also disables the check, so any URL could be submitted. |
| `file_extensions` | `jpg,png,jpeg` | Comma-separated list of allowed file extensions; the upload dialog offers the matching image types. Images are converted to JPEG, WebP or PNG before the upload, so allow at least one of them (with JPEG also `png` for images with transparency). |
| `check_mime` | `1` | Check that the MIME type of an uploaded file matches its extension. |
| `reencode_images` | `1` | Re-encode JPEG, PNG, GIF, WebP and BMP images with GD before they are stored: removes metadata (EXIF incl. GPS position) and data hidden in the file; the EXIF orientation is applied. Animated GIFs keep only their first frame. Requires the PHP extension GD. |
| `random_file_name` | `1` | Store every upload with a random file name (32 hex characters + extension), so the public URLs of uploaded images can not be guessed. Disabled: the file name sent by the browser is kept (duplicates get `_01`, `_02`, … – easy to guess). |
| `obscure_dir` | `0` | Store every upload in a random subfolder (not needed with `random_file_name`). |
| `max_file_size` | `10240` | Maximum file size in KB, checked in the upload dialog and on the server. `0` = no own limit (PHP and TYPO3 limits still apply). |
| `max_image_width` | `2000` | Maximum image width in pixels. The upload dialog scales wider images down, the server rejects them. `0` = no limit. |
| `max_image_height` | `2000` | Maximum image height in pixels, like `max_image_width`. `0` = no limit. |
| `rate_limit` | `60` | Maximum upload requests per hour and frontend user (not logged in: per IP address); further requests get HTTP 429. `0` = no limit. |

### 4.2 Cleanup of unused uploads

Every upload is tracked in the table `tx_uppload_upload` (uploaded when, submitted with a form, stored Powermail mail).
The console command `uppload:cleanup` deletes images that are no longer needed, plus empty subfolders:

| Option | Deletes |
|--------|---------|
| (none) | images never submitted with a form, older than `--min-age` days (default 2) |
| `--without-mail` | also submitted images without a stored (not deleted) Powermail mail |
| `--max-age=<days>` | every image older than the given days, also of stored mails (retention period; default 0 = never) |
| `--untracked` | also untracked files in the upload folder (e.g. uploaded before 2.0.0) not referenced by a stored mail |
| `--dry-run` | nothing, only lists the files |

Run it with the scheduler task "Execute console commands" or a cron job.

```bash
vendor/bin/typo3 uppload:cleanup --dry-run
vendor/bin/typo3 uppload:cleanup --without-mail --max-age=90
```

### 4.3 Changelog

See [Changelog.md](Changelog.md).

### 4.4 Release Management

Uppload uses [**semantic versioning**][4], which means, that
* **bugfix updates** (e.g. 1.0.0 => 1.0.1) just includes small bugfixes or security relevant stuff without breaking changes,
* **minor updates** (e.g. 1.0.0 => 1.1.0) includes new features and smaller tasks without breaking changes,
* and **major updates** (e.g. 1.0.0 => 2.0.0) breaking changes wich can be refactorings, features or bugfixes.

### 4.5 Contribution

**Pull Requests** are gladly welcome! Please read [CONTRIBUTING.md](CONTRIBUTING.md) first: it describes how to report
issues (and security problems), the development environment, the checks before a pull request and the code conventions.


[1]: https://getcomposer.org/
[2]: https://extensions.typo3.org/extension/uppload/
[3]: https://github.com/Kephson/uppload
[4]: https://semver.org/
[5]: https://docs.typo3.org/p/ehaerer/uppload/main/en-us/

