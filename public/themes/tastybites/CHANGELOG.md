# Changelog

All notable changes to the TastyBites theme are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.1] - 2026-12-14

### Added

- `CHANGELOG.md`, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
- Theme screenshot (`screenshot.png`) for the theme browser.
- `theme_version` field in `theme.ini`.

### Fixed

- Comment loading now clears stale results before rendering, avoiding duplicated comment lists.
- A failed comment request keeps the "Load More Comments" button enabled so visitors can retry, and exposes the error message through `#comments-error` for assistive technology.
- Stale SHA-384 integrity hash for `assets/js/load-comment.min.js` in `footer.php`. Browsers could block the script, silently breaking comment loading.
- README links and command paths now point to the Scriptlog repository root and include the changelog.
- Documentation license line now states GPL-2.0, matching `LICENSE` and the release metadata.
- Documentation version and last-updated date now match the theme release.
- Documentation now reports the actual 140-key translation set shared by all seven locales.

### Security

- Restored valid Subresource Integrity (SRI) enforcement for the comment-loading script by regenerating its hash.

## [1.1.0] - 2026-12-08

### Added

- Shared partials for cards, metadata, pagination, and comments, applied across the home, blog, category, archives, search, privacy, sidebar, single post, tag, and 404 templates.
- Internationalization layer with translation loading, active-locale detection, and a language switcher, covering `en`, `ar`, `zh`, `fr`, `ru`, `es`, and `id`.
- CSRF token to the comment form.
- `README.md` and `TASTYBITES_FIX_LOG.md`.

### Changed

- Comment totals now reflect the actual number of comments.
- Post thumbnails, slideshow, and download handling in the media helpers.
- Navigation and menu helpers.
- Widget and stylesheet cleanup in `assets/`.
- `theme.ini` theme metadata.
- Updated `TASTYBITES_DOCUMENTATION.md` and language translations.

### Fixed

- Output escaping in templates and helpers via `theme_escape_html`.
- Header and footer rendering, including static asset integrity and i18n.
- Cookie consent escaping and translations.
- Download expiry and file type checks.
- Post helper functions.
- Language file key parity and fallback text.

### Security

- Escaped user-facing output to prevent HTML injection.
- Validated download expiry and file types.

## [1.0.0] - 2026-11-30

### Added

- Initial TastyBites project tag.

[Unreleased]: https://github.com/scriptlog/tastybites/compare/v1.1.1...HEAD
[1.1.1]: https://github.com/scriptlog/tastybites/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/scriptlog/tastybites/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/scriptlog/tastybites/releases/tag/v1.0.0
