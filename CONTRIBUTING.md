# Contributing to uppload

Thank you for helping to improve the TYPO3 extension `uppload` (image upload field for Powermail).

## Report issues

- Search the [issue tracker](https://github.com/Kephson/uppload/issues) first, maybe the problem is already known.
- Describe how to reproduce the problem: TYPO3, Powermail and PHP versions, the extension settings, the browser and,
  for upload errors, the HTTP status and the `messageKey` of the JSON response (browser developer tools → network).
- Bugfixes are only accepted if the problem can be reproduced.
- Please discuss new features in an issue before you open a pull request. Not every feature is relevant for most users,
  and the extension should stay simple.

### Security issues

Do **not** report security problems in a public issue. Report them privately with
[Report a vulnerability](https://github.com/Kephson/uppload/security/advisories/new) in the Security tab of the
repository, or write to the maintainer (e-mail address in `ext_emconf.php`). Please describe the problem and how to
reproduce it.

## Pull requests

- Fork the repository and create a branch from `development`; pull requests go to `development`, `main` contains the
  released state. The branch `TYPO3_11` contains version 1.x for TYPO3 11.
- Link the issue the pull request solves.
- Keep pull requests focused on one topic and write code, comments, documentation and commit messages in English.
- Add user-facing changes to the `unreleased` section of [Changelog.md](Changelog.md), breaking changes under
  "Breaking".
- Update the documentation in `Documentation/` and the `README.md` when behaviour or settings change.

## Development environment

The repository contains a [DDEV](https://ddev.com/) configuration (PHP 8.2, Node.js 24):

```bash
ddev start
ddev composer install
ddev npm install
```

Composer installs into `.Build/` (vendor, binaries and web root).

### Local test site

`ddev setup-test-site` sets up TYPO3 at https://uppload.ddev.site/ for manual tests in the frontend:

- site configuration with the site sets of Fluid Styled Content, Felogin, Powermail and uppload,
- a login form and a Powermail form with name, email and image upload field on the start page,
- backend user `admin` / `Uppload-Admin-1`, frontend user `tester` / `Uppload-Tester-1`.

Sent mails are shown by `ddev mailpit`, stored mails are in the folder "Data" in the backend.
`ddev setup-test-site --reset` removes the installation (all database tables, `config/system/settings.php`,
`config/sites/`, `var/`, `fileadmin/`) and sets it up again. The test site is for local development only.

## Checks before a pull request

All PHP checks and tests run with one command (`composer.json` normalization, PHP lint, coding guidelines with
php-cs-fixer, Rector, Fractor, PHPStan, unit and functional tests):

```bash
ddev composer ci
```

Single checks: `ddev composer run-script --list` shows all `ci:*` scripts. Coding guideline and Rector findings can be
fixed automatically with `ddev composer fix:php:cgl` and `ddev composer fix:php:rector`. Functional tests use SQLite
(`typo3DatabaseDriver`, any database supported by `typo3/testing-framework` works).

The documentation (docs.typo3.org format) is rendered with Docker, output in `Documentation-GENERATED-temp/`
(not committed):

```bash
docker run --rm --pull=never -v "$(pwd)":/project ghcr.io/typo3-documentation/render-guides:latest \
    --config=Documentation --no-progress --fail-on-log
```

Add tests for new behaviour: unit tests in `Tests/Unit/`, tests of the upload endpoint in `Tests/Functional/`.
GitHub Actions (`.github/workflows/ci.yml`) runs all these checks and tests for every push and pull request.
The upload dialog itself has no automated tests: please also test uploads in the frontend (logged in and, if relevant,
anonymous) and the form submit with your change.

## JavaScript and CSS

The upload dialog is built with webpack from `Resources/Private/JavaScript/` and `Resources/Private/Stylesheet/`.
The build output in `Resources/Public/Uppload/` is committed, so run the build after every change and commit the result:

```bash
ddev npm run build
```

- Error keys sent by the server must be listed in `SERVER_ERROR_KEYS` in `uploader.js` and translated in all files in
  `Resources/Private/I18n/`.
- New languages of the upload dialog: see "Add a language to the upload dialog" in the developer documentation.

## Code conventions

- `declare(strict_types=1);` in every PHP file (except `ext_emconf.php`), the file header comment of the extension and
  typed properties, parameters and return values.
- Classes are `final` unless they are meant as base classes.
- Services get their dependencies by constructor injection (`Configuration/Services.yaml`), no
  `GeneralUtility::makeInstance()` for services.
- Exceptions use 10-digit random codes. New exception classes need an HTTP status in `Upload::getStatusCode()`.
- New settings go into `ext_conf_template.txt`, get a typed getter with a default in `ExtensionSettings` and are
  documented in `Documentation/Configuration/Index.rst` and the `README.md`.
- New allowed file types need an entry in `Classes/Statics/MimeTypes.php`.
- Formatting follows `.editorconfig` (LF line endings): 4 spaces for PHP and HTML, 2 spaces for JavaScript, YAML and
  TypoScript, tabs for JSON and XLIFF.

## Get help

For general TYPO3 questions see [typo3.org/help](https://typo3.org/help), for Powermail its
[documentation](https://docs.typo3.org/p/in2code/powermail/13.4/en-us/).
