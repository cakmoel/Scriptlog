# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## Quick Links

- [Latest Release](#1180---2027-01-01)
- [All Releases](#releases)

---

## Releases

## [1.18.0] - 2027-01-01

### Added
- **Release tooling**: production build script (`build-release.sh`) with BATS coverage for release packaging.
- **Installer**: setup checks now require the `curl` and `openssl` PHP extensions.

### Changed
- **Installer**: hardened installer flow, runtime directory permissions, and release/build handling.
- **Dependencies**: bumped `voku/anti-xss` to 4.2.3 and refreshed the runtime lock; bumped `phpstan/phpstan` to 2.4.1 (dev).

### Fixed
- **Core**: show a friendly page when required PHP extensions are missing.
- **Installer**: invalidate the OPcache entry when purging the installer, and handle Windows permission checks during directory preparation.
- **Console**: synced CLI hardening and validation fixes.
- **Utility**: clear the stat cache after repairing session save-path permissions.
- **Perf tooling**: corrected `deepshit.sh` `PHP_ETC_DIR` default and phase 3 coverage command.

### Removed
- **Repository**: removed tracked `report/` directory from version control.

### Security
- **Web server rules**: hardened `.htaccess` by blocking `bin/` and `public/files/cache/` from web access.

### Deprecated
- None

### Notes
Minor release for v1.17.0. Hardens installer and web-server rules, adds a production build script and installer extension checks, and includes CLI/runtime fixes. No database schema changes.

### Codename
**Maleo Senkawor** (retained)

### Comparison
- **Previous release**: v1.17.0
- **Full comparison**: `v1.17.0...v1.18.0`

---

## [1.17.0] - 2026-12-24

### Added
- **Scriptlog CLI**: new commands for cache, plugin, theme, mail, language and translation management, key rotation, backup/restore and import/export, plus database migrate, seed and headless install commands.
- **Bootstrap**: tiered utility loading and opcache preload for faster request startup.
- **Dependencies**: `filp/whoops` 2.19.5 and `voku/anti-xss` 4.2.0.

### Changed
- **Nginx**: hardened config writer and extracted filename helper.
- **README**: simplified PHP requirement and switched to the horizontal banner.

### Fixed
- **Security**: media ownership is normalized on uploads and enforced on deletion.
- **CI**: install `pdo_sqlite` for console cross-platform tests.
- **Coverage**: drop unused printf argument in the coverage budget.

### Removed
- None

### Security
- **Media ownership**: enforce media ownership on deletion and normalize media ownership on uploads.

### Deprecated
- None

### Notes
Minor release for v1.16.1. Adds new Scriptlog CLI commands (cache, plugin, theme, mail, language, translation, key rotation, backup/restore, import/export, database migrate/seed/headless install), tiered utility loading and opcache preload, with media ownership hardening. No database schema changes.

### Codename
**Maleo Senkawor** (retained)

### Comparison
- **Previous release**: v1.16.1
- **Full comparison**: `v1.16.1...v1.17.0`

---

## [1.16.1] - 2026-12-15

### Added
- None

### Changed
- **Dependencies**: `phpstan/phpstan` 2.4.0 (development dependency bump).

### Fixed
- **Admin user delete**: the delete control in the users list is now a real GET link carrying `Id` and `csrfToken`, with the confirmation prompt attached via a nonce-safe listener, so it works under the admin CSP (`script-src 'self'` with nonce and `script-src-attr 'none'`).
- **User delete errors**: a failed user deletion now surfaces the `userDeleteFailed` message instead of silently doing nothing.
- **Troubleshooting**: new entry for the admin user delete button blocked by CSP.

### Removed
- None

### Security
- **User management authorization**: `admin/index.php?load=users` actions (`default_user`, `new user`) and `UserController::remove()` are now restricted to administrators.

### Deprecated
- None

### Notes
Patch release for v1.16.0. Fixes the admin user delete button under CSP and restricts user management to administrators; no schema or API changes.

### Codename
**Maleo Senkawor** (retained)

### Comparison
- **Previous release**: v1.16.0
- **Full comparison**: `v1.16.0...v1.16.1`

---

## [1.16.0] - 2026-12-15

### Added
- **Scriptlog CLI**: `bin/scriptlog` adds `about`, `doctor`, `post:*`, `user:*` and `config:*` commands with JSON output, audit logging, dry-run and confirmation guards, and a dedicated CLI audit-log migration. Usage is documented in `docs/dev-docs/CLI_USAGE.md`.
- **Tastybites theme**: a new responsive blog theme with seven locales, RTL support, cookie consent, comment loading, search, archive, privacy and download templates.
- **CodeCity visualization**: an interactive 3D view of the codebase under `codecity/`, with a generator and a user guide.
- **Dispatcher unavailable page**: requests render a styled 503 page when `lib/core/Dispatcher.php` is missing instead of failing with a fatal error.
- **Subprocess coverage collection**: API runner and bootstrap request coverage are merged into the measured coverage report.

### Changed
- **Archive URLs**: Tastybites now uses the canonical `?a=YYYYMM` query format and zero-padded `/archive/MM/YYYY` permalinks, matching the blog theme and dispatcher routes.
- **Blog theme i18n**: dynamic welcome message and completed translations for Arabic, Spanish, French, Indonesian, Russian and Chinese.
- **Theme translation cache**: cached translations are aligned with the shipped theme strings.
- **Test isolation**: automated test runs are pinned to the disposable `blogware_test` database, and new controller, doctor and API tests use database-free doubles.
- **Dependencies**: `filp/whoops` 2.19.4, `phpmetrics/phpmetrics` 2.12.0 and `friendsofphp/php-cs-fixer` 3.95.33, with regenerated runtime manifests.
- **Service exceptions**: modernized `ServiceException` constructor and string cast.

### Fixed
- **Post resolution**: `PostModel` now resolves posts by slug and returns the correct related-posts result.
- **Comment loading**: the Load More control stays available after a failed fetch, and the comment feed always returns valid JSON.
- **Missing configuration**: `DbMySQLi` handles a missing `config.php` without a fatal error.
- **Installer purge**: stat and opcode caches are invalidated after the installer rewrites its entry point, so a stale wizard page is no longer served.
- **Theme output**: footer attribution, menu links and powered-by strings render correctly in every locale.
- **Archive helpers**: Tastybites archive URLs are padded and consistent in both permalink and query-string modes.

### Removed
- **AGENTS.md**: removed in favor of the maintained project documentation.

### Security
- **Web server rules**: `.htaccess` now denies direct access to `bin/`, runtime state and other sensitive paths, with the nginx sample updated to match.
- **CLI access**: mutating console commands require explicit confirmation, audit logging and CLI-only execution.

### Notes
Minor release for v1.15.1. Adds the Scriptlog CLI, the Tastybites theme and CodeCity visualization, with archive URL consistency and web-server hardening. No database schema changes beyond the optional CLI audit-log migration.

### Codename
**Maleo Senkawor** (retained)

### Comparison
- **Previous release**: v1.15.1
- **Full comparison**: `v1.15.1...v1.16.0`

---

## [1.15.1] - 2026-12-08

### Added
- **Installer E2E suite**: Playwright coverage for the installation wizard in root and sub-directory deployments, including a dedicated database reset helper, router and configuration. The suite now runs in the Playwright CI workflow.
- **Memory-check BATS coverage**: shell tests for `bin/memory-check.sh`.

### Changed
- **E2E reliability**: installer wizard clicks are deterministic, the installer suite is isolated from the default configuration, and locale fixtures are reseeded before runs.

### Fixed
- **Installer purge check**: `install/include/setup.php` clears PHP's stat cache before verifying that installation files were removed, so the check no longer trusts stale filesystem metadata.
- **E2E flows**: protected-post tests wait for the unlock form before filling it, destructive GET navigations carry the admin action token, and installer tests wait for the wizard redirect before asserting the base path.

### Notes
Patch release for v1.15.0. Test and CI hardening plus one installer fix. No schema or API changes.

### Codename
**Maleo Senkawor** (retained)

### Comparison
- **Previous release**: v1.15.0
- **Full comparison**: `v1.15.0...v1.15.1`

---

## [1.15.0] - 2026-12-07

### Added
- **Memory profiling toolkit**: `bin/memory-profile.php` and `bin/memory-check.sh` measure idle, PHP heap, process RSS and per-file memory for each front-end route, with optional Xdebug trace attribution and SPX profiles. Backed by `Scriptlog\Core\MemoryProfiler`, `Scriptlog\Core\XdebugMemoryTrace`, unit tests and the [Memory Profiling Guide](docs/dev-docs/MEMORY_PROFILING_GUIDE.md).
- **Admin action tokens**: `admin_action_token()` and `verify_admin_action_token()` authorize destructive admin actions that are dispatched over GET.
- **Production Composer manifest**: `bin/generate-composer-runtime.php` derives `composer-runtime.json` and `composer-runtime.lock` from `composer.json` and `composer.lock`.

### Changed
- **Admin GET actions**: delete, activate/deactivate, expire, regenerate, bulk, set-default and create-link actions now require the per-session `csrfToken`; the legacy GET status update for data requests was removed.
- **Post mutations**: object-level authorization now limits non-administrators to their own posts in both the admin panel and the REST API.
- **Profile management**: edits and deletions apply only to the authenticated account; request-supplied user IDs are ignored.
- **Theme handling**: directory names are validated and resolved inside the themes root before any write or recursive delete.
- **Database helpers**: `Db::dbUpdate()` rejects non-identifier column names, and language updates are restricted to known columns.
- **Search and front-end queries**: non-public posts are excluded, and API comment payloads no longer include author emails.
- **Excerpts**: only the trimmed excerpt is purified, and `htmLawed` runs in safe mode for post and page content.
- **Installer**: `tbl_api_idempotency` is required and a new administrator cannot be created while user accounts exist.
- **Locale routing**: `LocaleRouter` reuses an existing `LocaleDetector`, and PHP 8.5 trim masks are used consistently.

### Fixed
- Post updates use the URL-resolved post ID instead of the hidden form field.
- Theme activation, deactivation and deletion links carry the action token.
- `check_dbtable()` reports the real table existence state.
- Non-public posts no longer render through direct post URLs.
- Search results keep rendering the sanitized keyword.
- The memory profile `--help` output no longer emits an undefined variable warning.

### Removed
- Comment author email addresses from API responses.
- Legacy GET-based data request status updates.

### Security
- CSRF protection for destructive GET admin actions.
- Object-level authorization for post and profile mutations.
- Path traversal protection in theme services.
- SQL identifier validation in the update builder.
- Safe-mode HTML filtering for stored content.
- Non-public content and commenter emails are no longer exposed.

### Notes
Minor release for v1.14.2. Adds the memory profiling toolkit and a batch of security hardening. No new database schema changes.

### Codename
**Maleo Senkawor** (retained)

### Comparison
- **Previous release**: v1.14.2
- **Full comparison**: `v1.14.2...v1.15.0`

---

## [1.14.2] - 2026-12-04

### Fixed
- **Search reflection hardening**: the search results page now renders the sanitized keyword returned by `SearchFinder`, so HTML payloads such as `<img src=x onerror=alert(1)>` cannot be reflected into the search input. Angle brackets and FULLTEXT operators are stripped server-side.
- **Regression coverage**: added a controller test asserting that the sanitized keyword is exposed to the theme.

### Security
- **Reflected XSS**: prevent raw user input from being reflected in the search field value.

### Notes
Patch release for v1.14.1. No schema or API changes.

### Codename
**Maleo Senkawor** (retained)

### Comparison
- **Previous release**: v1.14.1
- **Full comparison**: `v1.14.1...v1.14.2`

---

## [1.14.1] - 2026-12-04

### Fixed
- **Page cache resilience**: `page_cache_generation()` now falls back to the default generation when the settings store is unavailable, so cache key derivation never fails in degraded or database-less environments.
- **Test isolation**: the unit suite no longer needs a database connection to derive page cache keys, restoring green CI runs without MySQL.

### Notes
Patch release for v1.14.0. No schema or API changes.

### Codename
**Maleo Senkawor** (retained)

### Comparison
- **Previous release**: v1.14.0
- **Full comparison**: `v1.14.0...v1.14.1`

---

## [1.14.0] - 2026-12-04

### Added
- **Idempotent API writes**: mutating REST endpoints now accept an `Idempotency-Key` header and replay the original outcome on safe retries. Reusing a key with a different payload returns `409 Conflict`.
- **Idempotency persistence**: new `tbl_api_idempotency` table, `ApiIdempotencyDao`, and `install/migrate-api-idempotency.php` migration for existing installations.
- **Versioned full-page cache**: the cache key now includes a `cache_generation` setting, with `CacheVersionInterface`, `CacheVersionService`, `ConfigurationDao::bumpCacheGeneration()`, and `install/migrate-cache-generation.php`.
- **API conditional lists**: collection ETags now include pagination, sorting, and representation filters so a cached body is never reused for a different query.
- **Health probe**: `GET /api/v1/health` now checks database connectivity and reports it in the response.

### Changed
- **API contract version**: the service descriptor reports `1.1.2`, matching `openapi.json`.
- **Rate-limit identity**: only API keys verified against `tbl_api_keys` receive a dedicated bucket; arbitrary header values fall back to IP accounting. Rate-limit settings are loaded through `ConfigurationService` in one prepared query.
- **Theme cache invalidation**: theme activation and deactivation bump the cache generation in the same transaction as the theme write.
- **Locale cache handling**: locale-bearing visitors bypass the full-page cache instead of sharing a locale-keyed entry; the early cache bootstrap also avoids starting a session for them.
- **Search routing**: `?q=` requests use `SearchController`, so honeypot and rate-limit rules apply consistently, with `403`/`429` status propagation to the theme renderer.
- **Public API visibility**: category post counts exclude non-public posts, and post topic lookups expose active topics only.
- **Installer and rewrite rules**: sub-directory installs are supported across API routing, admin redirects, `.htaccess`, nginx, and IIS rules; `locale` routes are recognized, and migration scripts are blocked from web access.
- **Theme admin actions**: activation and deactivation controls use CSP-safe event listeners instead of inline `javascript:` URLs.
- **API error handling**: uncaught exceptions are logged server-side and return a generic client message instead of internal details.
- **PHP 8.5/8.6 compatibility**: explicit trim masks and safer license suffix and environment value handling avoid new deprecations.
- **Dependency refresh**: voku/anti-xss 4.1.50, php-cs-fixer 3.95.32, phpstan 2.3.7, and vlucas/phpdotenv 5.8.1.

### Fixed
- **Sub-directory API routing**: `/weblog/api/v1/...` requests now normalize to the same routes as root installations.
- **Sub-directory admin redirects**: language switches preserve the installation base path instead of producing `/admin/weblog/admin/...`.
- **API rate-limit settings**: missing settings fall back to safe defaults instead of failing the request or issuing one query per setting.
- **Locale switch redirects**: absolute, protocol-relative, and backslash targets are rejected, and the install base path is handled correctly.
- **Permalink updates**: writing `.htaccess` now replaces only the generated ScriptLog block and preserves operator rules.
- **Hidden categories**: public category endpoints no longer return inactive topics by ID.
- **Database prefix mapping**: `tbl_api_idempotency` participates in prefixed table-name rewriting.
- **Health checks**: a lost database connection degrades the endpoint to `503 Service Unavailable` instead of reporting healthy.

### Removed
- None

### Security
- **Idempotency replay**: duplicate write retries cannot create duplicate resources, and key reuse with a different payload is rejected.
- **Rate-limit spoofing**: unverified API-key headers cannot select a dedicated rate-limit bucket.
- **Information disclosure**: API responses no longer expose exception messages or stack details.
- **Migration scripts**: DDL migrations reject non-CLI execution and are denied by the generated web-server rules.
- **Locale cache isolation**: visitor-specific locale state bypasses the shared page cache instead of relying on key partitioning.
- **Hidden content**: public API reads filter non-public posts and inactive categories.

### Deprecated
- None

### Notes
This minor release adds backward-compatible API retry safety, versioned page-cache invalidation, database-aware health reporting, and sub-directory routing fixes. Existing installations should run:

```bash
php install/migrate-cache-generation.php
php install/migrate-api-idempotency.php
```

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.13.1
- **Full comparison**: `v1.13.1...v1.14.0`

---

## [1.13.1] - 2026-11-20

### Added
- **Login CAPTCHA UI coverage**: new `e2e/login-captcha-ui.spec.ts` verifies JPEG rendering, layout-safe dimensions, fresh captcha on reload, and a usable re-rendered form after a wrong code.

### Changed
- None

### Fixed
- **Playwright CI database import**: the seeded `blogware_e2e` database is now imported with SSL disabled, matching the ephemeral MariaDB service and restoring the E2E workflow.
- **E2E database helpers**: GDPR, TastyBites, and RestoBlog fixtures now disable SSL for `mysql` CLI calls so browser tests reach the test database in CI.
- **Locale-aware page cache**: full-page cache keys now include the active locale, preventing an English cached page from being served after switching to Arabic in RTL browser tests.

### Removed
- None

### Security
- None

### Deprecated
- None

### Notes
Patch release for continuous-integration reliability, login CAPTCHA UI coverage, and locale-aware page caching. No database schema, configuration, or REST API behavior changed.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.13.0
- **Full comparison**: `v1.13.0...v1.13.1`

---

## [1.13.0] - 2026-11-20

### Added
- **Early page-cache serving**: anonymous GET cache hits are served before the full framework bootstrap while preserving security headers, CSP nonce, and a fresh comment-form CSRF token.
- **Parse-once translation cache**: `TranslationLoader` writes PHP cache files alongside JSON caches and invalidates both on refresh.
- **Environment-driven strict runtime mode**: `SCRIPTLOG_STRICT_PHP_SECURITY` can now be supplied by the process environment, `$_ENV`/`$_SERVER`, or `.env`.
- **Installer environment defaults**: new installs write `APP_ENV=production`, `APP_DEBUG=false`, and `SCRIPTLOG_STRICT_PHP_SECURITY` to `.env`.
- **Shared security-header helpers**: new utilities mint CSP nonces and refresh dynamic cached markup consistently.
- **Developer APIs**: added `scriptlog_env_file_value()`, `scriptlog_php_security_is_strict()`, `scriptlog_apply_error_display_policy()`, `scriptlog_send_security_headers()`, `scriptlog_define_csp_nonce()`, `page_cache_refresh_dynamic_markup()`, `AdminActionRegistry::registerClass()`, `ScriptlogCryptonize::resetCipherKeyCache()`, and `PhpRuntimeSecurityGuard::renderUnavailable()`.
- **Documentation**: added DEEPSHIT guide/report and refreshed developer, i18n, testing, troubleshooting, and PHP runtime hardening guides.

### Changed
- **Bootstrap composition root**: service wiring is split into focused helpers, admin commands register lazily, and several per-request values are memoized.
- **CSPRNG-only token material**: auth tokens, CAPTCHA codes, download identifiers, form tokens, activation keys, salts, and encryption IVs now use `random_bytes()`/`random_int()` paths.
- **Page cache enabled by default**: `APP_CACHE` is now `true`; cached pages refresh per-visitor CSP nonces and CSRF tokens, and HTMX fragment requests bypass the full-page cache.
- **Download grant lifetime**: the default expiry is now 1 hour instead of 8 hours for new installs and defaults.
- **API entry point**: hard dependencies use plain `require`, duplicate OpenAPI utility declaration was removed, and route closures/phpdocs were simplified.
- **ApiRouter registration methods now return void** instead of `$this`. No in-repo caller used fluent chaining.
- **Dependency refresh**: Medoo 2.6.1 and php-cs-fixer 3.95.30.
- **Installer and platform messaging**: installer recognizes Caddy, lighttpd, Hiawatha, Tengine, and openresty; README states PHP 8.3+.
- **Static-analysis and docblock cleanup** across API controllers, DTOs, DAOs, services, handlers, utilities, and tests.

### Fixed
- **4xx error statuses** are no longer rewritten into 301 redirects.
- **GDPR/privacy UI** renders deletion alerts only when non-empty.
- **API routing/bootstrap** handles missing hard dependencies, duplicate declarations, and session/bootstrap ordering more reliably.
- **Download settings** use `DownloadSettings::DEFAULT_EXPIRY_HOURS` consistently in the admin UI.
- **Request guards** reject non-numeric post/page/category IDs early and avoid server-load division by zero.
- **Translation caches** use locked writes, stale PHP-cache invalidation, and safer JSON decoding.
- **E2E stability**: rate-limit assertions, GDPR fixtures, autocomplete keywords, plugin manifests, and HTTP/HSTS probes are more deterministic.
- **Stale tests** now match the 1-hour download expiry and single `searchPost` export.

### Removed
- Insecure RNG fallbacks from security-sensitive flows, including RandomLib medium-strength tokens, `mt_rand()` activation keys/salts/CAPTCHA answers, and `ircmaxell_random_generator()` token/IV/download identifiers.
- Redundant `prevent_injection()` call after input is reduced to `[A-Za-z0-9_]`.
- Duplicate `require_once` calls in `api/index.php` and the duplicate `searchPost` export key in `Bootstrap`.
- No database tables, columns, or configuration keys were removed.

### Security
- **Runtime guard**: strict mode honors `.env`, logs full diagnostics server-side, and returns a generic 503 (JSON for API requests) without leaking versions, paths, or stack traces.
- **Production error policy**: `display_errors` and `display_startup_errors` are forced off and `log_errors` is enabled outside development.
- **Download grants**: redemption re-checks stored requester IP plus current media access/status, fails closed on mismatch, and records failed attempts.
- **CAPTCHA**: CSPRNG answers, randomized rendering, no-cache headers, internal error logging, and a 500 response on generation failure.
- **Cached responses**: CSP nonces and comment-form CSRF tokens are re-minted per request so cached HTML cannot weaken script or form security.
- **Apache hardening** and expanded security e2e coverage for disclosure, traversal, XSS, SSRF, HSTS, and Secure cookies.

### Deprecated
- `RandomLib`-backed helpers are deprecated for security-sensitive use; new security-sensitive code must use the CSPRNG helpers.

### Notes
Minor release focused on performance caching, security hardening, static-analysis cleanup, and reliability fixes. No database schema change, configuration removal, or REST API version bump. Existing installations retain their current `.env` and strict mode remains opt-in by default.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.12.0
- **Full comparison**: `v1.12.0...v1.13.0`

---

## [1.12.0] - 2026-11-09

### Added
- **PHP runtime security guard**: New `Scriptlog\Core\PhpRuntimeSecurityGuard` evaluates the running PHP build against CVE-2026-109618 (OOM-corruption RCE), CVE-2026-109619 (stale-global-state RCE), and the informational CVE-2026-115560. `report()` writes one audit line for an affected runtime and `enforce()` fails closed when `SCRIPTLOG_STRICT_PHP_SECURITY` is enabled.
- **PHP security CLI gate**: New `bin/php-security-check.php` prints the patched-release matrix (8.2.35+, 8.3.36+, 8.4.27+, 8.5.12+) and the INI knobs the advisories identify as exploitation paths.
- **Runtime hardening guide**: New `docs/dev-docs/PHP_RUNTIME_HARDENING.md` documents verification, upgrade, and hardening steps.
- **Front-controller API hand-off**: New `lib/utility/api-request.php` lets `index.php` dispatch `/api/*` to `api/index.php` on servers without an explicit API rewrite (DDEV/nginx, PHP's built-in server, default LiteSpeed). Covered by `tests/unit/ApiFrontControllerHandoffTest.php`.
- **Installer nginx API location**: The generated nginx configuration now writes the `/api/` location block before the catch-all.
- **Theme and security e2e coverage**: New Playwright suites for the Restoblog and Tastybites themes, admin plugins, admin UI parity, blog search API routing/autocomplete, and security hardening (disclosure, traversal, XSS, SSRF).
- **Specifications**: New specs for security hardening, HTML injection, SSRF, and blog search API routing.

### Changed
- **Front-controller ordering**: `index.php` resolves the API hand-off before `lib/main.php` bootstraps, and `ob_start()` runs after the hand-off so the API keeps its own bootstrap order.
- **Bootstrap wiring**: `lib/main.php` invokes the PHP runtime guard and `lib/utility-loader.php` loads the API hand-off helper.
- **Dependency refresh**: PHPUnit 9.6.38, Symfony Config/Filesystem 5.4.56, and related polyfills; the Composer audit is clean.
- **Metrics script**: `composer metrics` now runs `php bin/phpmetrics`.
- **Load-test accounting**: `load-test.sh` distinguishes expected non-2xx probe responses (for example the 404 scenario) from unexpected failures in its CI gate.
- **Documentation**: Developer, Testing, and Troubleshooting guides updated; Troubleshooting issue 55 covers the nginx/DDEV API routing failure.

### Fixed
- **API routing on nginx/DDEV**: `/api/v1` no longer renders the theme 404 (or the HTML search page), so sidebar autocomplete and external API clients receive JSON.
- **Installer nginx rewrites**: Fresh nginx installs now include the API location block.
- **Load-test false positives**: Intentional 404 probes no longer fail the combined error-rate gate.
- **Coding-standard violations**: PHPCS now passes across `lib/`.
- **Dev dependency advisories**: Patched the two Symfony advisories reported by `composer audit`.

### Security
- **Runtime advisory guard**: Affected PHP builds are logged, and regulated deployments can fail closed.
- **Security e2e coverage**: New suites assert source-disclosure, path-traversal, SQL-injection, XSS, and SSRF expectations.
- **Dependency advisories**: Symfony Config and Filesystem updated to patched 5.4 releases.

### Deprecated
- None

### Removed
- **structarmed**: Removed the obsolete structarmed configuration files and dependency.

### Notes
Minor release focused on PHP runtime hardening, API routing reliability, and expanded end-to-end security coverage. No public API, database schema, or configuration breaking changes. Run `php bin/php-security-check.php` before deploying.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.11.0
- **Full comparison**: `v1.11.0...v1.12.0`

---

## [1.11.0] - 2026-11-04

### Added
- **Per-theme asset minifier scoping**: The theme asset minifier now scopes rebuilds to each theme directory and cache-busts rebuilt assets with digest-based tokens, so assets no longer collide across themes.

### Changed
- **Plugin list actions**: The plugin management list now renders enable/disable and delete action forms inline within the action button row.

### Fixed
- **Consent banner**: The minified consent banner bundle is rebuilt and keeps working when cookie values fail to decode.
- **Summernote image uploads**: Image uploads through the rich-text editor are now covered by CSRF validation.

### Security
- **Media mutation authorization**: Media edit, meta-update, and download operations now authorize the acting user against the media owner or a privileged role.
- **Media edit context**: Media edit requests bind the submitted `media_id` to the target record and reject mismatches.
- **Runtime state directory protection**: Generated Apache, Nginx, and IIS configurations deny web access to `public/log` and runtime cache directories.
- **Password reset key generation**: Reset keys are now generated with a cryptographically secure random generator.

### Deprecated
- None

### Removed
- None

### Notes
Minor release focused on theme asset pipeline improvements and security hardening for media, plugin actions, and runtime state directories. No public API, database schema, or configuration breaking changes.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.10.1
- **Changes since v1.10.1**: 14 commits

---

## [1.10.1] - 2026-10-31

### Fixed
- **PHPUnit error handling**: The test bootstrap now forces `APP_DEVELOPMENT`, so database-free CI runs no longer fall through to `direct_page()` and fail on an undefined `APP_HOSTNAME`
- **Prism.js fixture seeding**: `e2e/blogware_e2e.sql` now seeds post `99901` (`prismjs-fixture-post`), so the Playwright suites can load the server-rendered fixture
- **Exception constructors**: `DbException`, `ModelException`, and `ProviderException` no longer overwrite their `$code` argument before passing it to the parent constructor, resolving PHPStan's unused-parameter findings
- **Default post image asset**: `public/files/pictures/nophoto.jpg` is now tracked, so fresh checkouts no longer return 404 for posts without a featured image

## [1.10.0] - 2026-10-31

### Added
- **Plugin integrity manifests**: Every plugin installed through the admin panel now records a SHA-256 digest over `plugin.ini` plus all PHP files in its directory (`tbl_plugin.plugin_manifest`); activation refuses files that no longer match
- **Plugin manifest migration**: New CLI-only `install/migrate-plugin-manifest.php` adds the integrity column idempotently and supports an explicit `--backfill` for existing installations
- **Plugin schema SQL allowlist**: New `validate_plugin_schema_sql()` permits only `CREATE TABLE`, `CREATE INDEX`, `ALTER TABLE ... ADD`, and `INSERT` statements against the plugin's own tables, rejecting multi-statements, comments, and destructive DDL/DML
- **Plugin audit logging**: New `plugin_audit_log()` writes structured JSONL entries for install, activation, manifest rejection, and schema rejection events
- **Environment detection utility**: New `scriptlog_app_is_development()` resolves `APP_DEVELOPMENT`, `APP_DEBUG`, and `APP_ENV` with a safe non-development default, and `scriptlog_scrub_server_secrets()` removes credentials from `$_SERVER`
- **Administrator-only plugin mutations**: New `PLUGIN_MANAGE` action constant gates install, activate, deactivate, and delete; plugin listing remains available to managers
- **Protected-post derived session keys**: New `decrypt_post_with_key()` decrypts using a keyed digest instead of storing the plaintext password in the session
- **Rate-limit and unlock-log hardening**: The rate-limit cache and failed-unlock log directories now receive a deny-all `.htaccess` file
- **Prism.js browser coverage**: Ten Playwright specs plus shared fixtures cover highlighting, inline code, plugins, RTL, CSP, console errors, double initialization, and accessibility
- **Playwright Test Agents guide**: New `docs/dev-docs/PLAYWRIGHT_AGENTS_GUIDE.md` documents the planner, generator, and healer workflow
- **Troubleshooting coverage**: Expanded guide entries for bootstrap guard failures, admin UI, and plugin integrity issues

### Changed
- **Theme upload flow**: `ThemeController` now separates form rendering, upload extraction, validation, and installation into focused helpers
- **Plugin upload flow**: The plugin directory is derived from the archive name and must match `plugin.ini`; the manifest digest is computed before the row is written, and invalid uploads render the form with errors instead of redirecting silently
- **Search combobox accessibility**: The suggestion list now uses `aria-activedescendant` while DOM focus stays on the input, and the active option is scrolled into view inside the popup
- **Pagination markup**: The shared paginator partial wraps the existing pagination `<ul>` in a labelled `<nav>` instead of nesting a second `<ul>`
- **Prism.js focus indicator**: The copy button restores a visible `:focus-visible` outline that the theme reset previously removed
- **Controller and service finality**: Controllers and services are marked `final` where they are not intended for extension
- **Scheduled post throttle signature**: `publishDuePostsThrottled()` now declares `string`/`int` parameters and an `int` return type
- **PHP runtime guidance**: README and Developer Guide recommend PHP 8.3+ while documenting the retained PHP 7.4 compatibility floor
- **Documentation**: Database Schema, Plugin Developer, Theme Developer, Testing, and Troubleshooting guides updated for manifests, upload rules, SRI hashes, and test counts

### Fixed
- **Rate limiter failure handling**: An unwritable counter file now fails open with a log entry instead of raising a warning, and the default cache path no longer produces a doubled directory separator
- **Spurious 301 responses**: The shutdown handler promotes only genuine fatal errors, so suppressed warnings and notices can no longer turn a successful request into a redirect
- **API session bootstrap**: `api/index.php` no longer re-registers the session save handler while a session is active, fixing 301 loops that surfaced as generic search errors
- **Protected post legacy sessions**: Existing plaintext-password sessions still unlock once and are migrated to the derived key
- **Language switch type safety**: `?switch-lang[]=x` and other non-scalar values are ignored instead of raising a `TypeError` in the debug handler
- **Privacy policy CSRF ordering**: The form token is generated only after POST validation, so submissions no longer fail intermittently
- **Privacy deletion confirmation**: Data deletion requests now require the confirmation checkbox before submission
- **Installer table detection**: `check_table()` now requires the full expected table set and includes API keys, downloads, themes licenses, consents, data requests, privacy, language, and translation tables
- **Whoops secret exposure**: Debug pages blacklist database, mail, key, and session credentials and no longer assume `app_url()` exists
- **Plugin upload cleanup**: Invalid or mismatched plugin archives are deleted and reported instead of leaving partial directories behind

### Security
- **Fail-closed plugin activation**: A missing, malformed, or mismatched manifest blocks activation before any plugin code is loaded and writes an audit entry
- **Plugin schema sandboxing**: Plugin `schema.sql` runs only through an allowlist that binds statements to the plugin's own tables
- **Credential scrubbing**: Dotenv-loaded secrets are removed from `$_SERVER` during bootstrap without altering `$_ENV`, and Whoops blacklists common secret keys
- **Protected-post session hardening**: Session state stores a keyed digest rather than the plaintext post password, with transparent migration for legacy sessions
- **Plugin management authorization**: Install, activation, deactivation, and deletion are restricted to administrators
- **Upload validation**: Plugins must match their declared directory and carry a valid integrity manifest; theme uploads retain per-form CSRF validation
- **Cache and log exposure**: Rate-limit counters and failed-unlock logs are protected by deny-all `.htaccess` files
- **Request input hardening**: The language switcher accepts only scalar two-letter locale codes

### Deprecated
- None

### Removed
- None

### Notes
Minor release focused on plugin supply-chain integrity, defense-in-depth for protected content, and request/bootstrap reliability. No public API, database schema, or configuration breaking changes. Existing installations should run `php install/migrate-plugin-manifest.php` and re-install or deliberately backfill plugins before activation. Test suite: 1,255 unit tests and 3,075 assertions passing (10 skipped); PHPStan clean.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.9.1
- **Changes since v1.9.1**: 84 modified files and 18 new files

---

## [1.9.1] - 2026-10-16

### Added
- None

### Changed
- **Admin skin cache-busting**: The admin skin stylesheet URL now appends the file modification time, ensuring browsers fetch fresh CSS after upgrades

### Fixed
- **CSRF token timing on privacy policy**: The form token is (re)generated only after POST validation, preventing token invalidation and intermittent "unpleasant attempt" rejections
- **Installer compatibility with direct-access guards**: The installer entry point defines the `SCRIPTLOG` constant before including utility files so setup runs cleanly with hardened includes
- **Admin list-table sorting indicators**: DataTables non-orderable targets now use negative indexes (`0, -1, -2`) so row-number and action columns stay unsortable on every list table regardless of column count
- **Sticky admin footer and sidebar cap**: Short admin pages keep the footer at the viewport bottom, and expanded submenus scroll internally instead of stretching page height
- **Alert heading level on posts list**: Error and success alerts use `h4` for correct heading hierarchy
- **Users list icon accessibility**: Dashboard breadcrumb icon marked `aria-hidden`

### Security
- **Direct-access guards on utility layer**: All `lib/utility/` helpers now abort with `defined('SCRIPTLOG') || die(...)` when requested directly, closing direct web access to include-only files

### Deprecated
- None

### Removed
- None

### Notes
Patch release focused on include-layer hardening and admin UI polish. 221 commits since v1.9.0 (3 fix/test commits carried from the v1.9.0 cycle plus 209 utility guard commits, 5 admin/installer fixes, and 4 version-doc bumps). Test-only changes (e2e data-request seed column, CSP nonce assertion) are not user-facing. No API, schema, or behavior breaking changes.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.9.0
- **Changes since v1.9.0**: 221 commits

---

## [1.9.0] - 2026-10-12

### Added
- **Comment honeypot anti-spam**: New `is_comment_honeypot_triggered()` helper and a hidden `website` field on the blog single-post template silently accept (without storing) bot-submitted comments
- **Per-IP comment throttling**: New `check_comment_throttle()` guards comment submissions with a sliding-window rate limit (10 per 10 minutes by default) returning `429 Too Many Requests` with a `Retry-After` header
- **Data request `request_updated` column migration**: New CLI-only `install/migrate-data-request-updated-column.php` adds and backfills the updated-at column for GDPR data requests
- **CSP nonces on inline scripts**: Every inline `<script>` in the admin and auth layouts now carries a `nonce` attribute generated from the `CSP_NONCE` constant, closing the remaining nonce gap in the Content-Security-Policy
- **Docblock and type coverage**: Corrected PHPDoc type annotations across more than 100 controllers, services, DAOs, models, and utilities, aligning signatures with PHPStan level-1 analysis

### Changed
- **Explicit SELECT column lists**: DAOs (`ConsentDao`, `DataRequestDao`, `LanguageDao`, `PrivacyLogDao`, `PrivacyPolicyDao`, `TranslationDao`) and selected queries now use dedicated `SELECT_COLUMNS` constants or explicit column lists instead of `*`, trimming per-request data transfer
- **`AppConfig::writeConfiguration()`**: Exported configuration files now embed the resolved payload inline rather than referencing the shared `$config` property
- **`LogError` / `PassPhraseKey`**: Static property access switched from `static::` to `self::` for private members
- **Development guide**: Clone path, version stamp, and `APP_VERSION` reference aligned with the current release

### Fixed
- **CSRF token timing on privacy policy**: The form token is now (re)generated only after POST validation, preventing token invalidation and intermittent "unpleasant attempt" rejections
- **`index.php` graceful failure**: The front controller now responds `500` with a clear message when neither `config.php` nor the installer is present, instead of fataling
- **Optional-dependency guards**: Archive bomb scanning skips cleanly when `BombScanner` is unavailable; user registration and sanitizer/tag helpers guard missing DAOs and non-object database results
- **Prepared-statement handling**: `DbMySQLi` returns `false` on failed prepared statements, and downstream callers handle it without raising fatal warnings
- **CIDR wildcard netmask, elapsed-week, plugin sort order, and unique-id calculations**: Explicit integer/float casts remove type-coercion edge cases
- **HTML escaper**: `escape_html()` returns `null` for empty input instead of emitting an invalid return value

### Security
- **`secure-http-headers` CSP directive**: The script-src policy now includes the shared nonce source, so nonce-tagged inline scripts are permitted while untagged inline execution remains blocked
- **Comment ingestion hardening**: Honeypot detection and per-IP throttling reduce bot comment spam and abuse
- **PHPDoc-driven static analysis**: Type corrections let PHPStan level-1 run clean, catching type mismatches that previously fell through

### Deprecated
- None

### Removed
- Redundant `empty()`/`isset()` checks flagged by PHPStan level-1 analysis

### Notes
Minor release focused on comment-spam defenses, CSP nonce hardening, and static-analysis-driven type corrections. 172 commits since v1.8.3 including 11 perf commits, 25 fix commits, 3 feat commits, 20 security commits, 8 chore commits, 2 refactor commits, 1 test commit, and 102 doc commits. The encrypted per-form CSRF slots, upload/download traversal guards, and XXE hardening from the v1.8.3 cycle are carried forward.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.8.3
- **Changes since v1.8.3**: 172 commits

---

## [1.8.3] - 2026-09-27

### Added
- None

### Changed
- None

### Fixed
- **GDPR E2E fixtures**: `clearRateLimiters()` in `e2e/gdpr-fixtures.ts` now clears stale PHP sessions, and `clearConsentCookies()` preserves session cookies, so CSRF tokens stay valid during GDPR Playwright runs (`ee8a0bf`, `46b9eff`).

### Removed
- None

### Security
- None

### Deprecated
- None

### Notes
Patch release for v1.8.2. Test-fixture only (`e2e/gdpr-fixtures.ts`); no production code, schema, or API changes.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.8.2
- **Changes since v1.8.2**: 2 commits

---

## [1.8.2] - 2026-09-27

### Added
- **Admin locale catalog with native labels**: New `admin_locales_catalog()` function returns a map of `lang_code => native name` with database-driven catalog synchronization and static request caching; falls back to seven supported languages when no DB connection is available
- **Native label select helpers**: New `admin_locale_select()` helper renders a native-name locale `<select>` with full XSS-safe attribute and label escaping; legacy locales not in the catalog are appended as uppercased-code options
- **`getImageRadioButton()` and `createPageMedia()` in PageService**: Delegated to `MediaDao` so controllers never build DAOs themselves; featured-image radio list for the page form
- **`boundwize/structarmed` dev dependency**: Structural analysis tool added to catch array-shape mismatches; CI configured with `--ignore-platform-reqs` for PHP 7.4 platform compatibility
- **`composer audit` integration**: Security audit now included in the `composer build` quality script

### Changed
- **Dependency injection in services**: `ExportService` now requires `UserDao` constructor parameter; `MigrationService` now accepts `UserDao` for import author lookups; `PageService` accepts `MediaDao`; `PostService` accepts optional `TopicDao` and `MediaDao` parameters
- **Controller refactoring**: `PostController` and `PageController` no longer hold direct `TopicDao`/`MediaDao` references; they delegate all DAO operations through `PostService` and `PageService` respectively
- **Class finality**: `PostController`, `PageService`, and `MigrationService` marked as `final` to prevent inheritance and enforce composition-based design
- **`APP_FILE_SIZE` and `MAX_SIZE` constants**: Numeric literals updated to underscore-separated notation (`1_048_576`, `1_000_000_000`) for improved readability
- **PHPStan baseline**: Fixed `empty()` variable false-positive in `sanitize-locale.php` to satisfy level-1 analysis

### Fixed
- **CSRF token persistence**: Submitted CSRF token is now preserved across policy saves so POST requests don't bounce on validation errors
- **PHPStan level-1 compatibility**: Resolved `empty()` variable analysis error in `sanitize-locale.php`

### Security
- **`boundwize/structarmed`**: Structural integrity analysis added to the build pipeline to detect array-shape mismatches and prevent silent data corruption
- **`composer audit` integration**: Security audit now included in the `composer build` quality script

### Deprecated
- **Direct DAO access in controllers**: Controllers should now delegate all data access through service layers rather than instantiating DAOs directly

### Notes
Patch release with admin locale catalog improvements, service-layer refactoring toward dependency injection, and structural analysis tooling. `PostController`, `PageService`, and `MigrationService` are now `final` to enforce composition-based design. `ExportService` and `MigrationService` now require `UserDao` injection. `PostService` accepts optional `TopicDao` and `MediaDao` for backward compatibility. CI configured with `--ignore-platform-reqs` to support `boundwize/structarmed` on the PHP 7.4 platform. 67 commits since v1.8.1 including 40 test commits, 5 fix commits, 2 feat commits, 3 refactor commits, 5 CI commits, and 1 docs commit.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.8.1
- **Changes since v1.8.1**: 67 commits

---

## [1.8.1] - 2026-08-31

### Added
- None

### Changed
- **Dependency updates**:
  - `catfan/medoo` 2.5.0 → **2.6.0**
  - `vlucas/phpdotenv` 5.6.4 → **5.7.0**
  - Dev: `friendsofphp/php-cs-fixer` 3.95.18/3.95.20 → **3.95.23**
  - Dev: `phpstan/phpstan` 2.2.8 → **2.2.9**

### Fixed
- None

### Removed
- None

### Deprecated
- None

### Security
- No new security advisories were introduced by this release. `composer audit` reports no vulnerable packages in the dependency tree.

### Notes
Patch release following v1.8.0: routine dependency bump to keep the runtime and development tooling current, plus documentation-only updates (reference diagrams, formatting normalization, corrected counts, and version stamps in the developer/testing/theme guides). No functional, user-facing, or breaking changes were introduced. All 2527 unit tests pass and CI on `main` is green.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.8.0
- **Changes since v1.8.0**: 10 commits (dependencies + documentation only)

---

## [1.8.0] - 2026-08-19

### Added
- **Centralized settings cache** (`app-settings.php`): New `app_settings()` reads all `tbl_settings` rows once per request into a memoized map; `app_setting()` fetches a single value with fallback default; `reset_app_settings_cache()` clears cache for tests and after admin writes. All setting-consuming utilities (`app_info()`, `app_reading_setting()`, `app_sitename()`, `app_tagline()`, `app_url()`) now read from the cache instead of issuing per-call database queries
- **Page Cache admin settings**: Full-page cache can now be toggled and configured from the General Settings admin UI — a checkbox to enable/disable and a numeric field for cache lifetime (60–86400 seconds, default 3600). `page_cache_is_enabled()` and `page_cache_ttl()` helpers read from `APP_CACHE` constant or database settings with precedence rules
- **`safe_zip_extract()`**: Defense-in-depth wrapper around ZipArchive that blocks path traversal (`../`), absolute paths, null bytes, symlink escapes, and zip-bomb archives; configurable skip patterns; used by `upload-plugin.php` and `upload-theme.php`
- **`sanitize_post_content()`** and `post_content_deny_attributes()`: Strips `style` attributes and event-handler attributes (`on*`) from post HTML; used by `ProtectedPostService`
- **SRI integrity hash sync**: `sync_integrity_hashes()` in `minify.php` scans theme templates for stale `integrity` attributes and recomputes `sha384` hashes after asset regeneration
- **`Tokenizer::getSelectorKey()`**: Stable HMAC-derived key for post-visibility selector encryption, replacing per-request randomness
- **`escape_html()` utility function**: Thin wrapper around `htmlspecialchars()` with `ENT_QUOTES` for consistent output escaping
- **Db statement cache**: `Db::prepareCached()` reuses `PDOStatement` instances for identical SQL within a request; cache capped at 64 entries and cleared on connection close
- **Theme caller memoization**: `theme_dir()` and `theme_identifier()` cache their return values per request via by-reference holders with `reset_theme_dir_cache()` / `reset_theme_identifier_cache()`
- **Public API info endpoint**: `ApiController::info()` returns application metadata (name, version, PHP version) without authentication
- **Cache settings in installer**: `cache_enabled=0` and `cache_lifetime=3600` seeded into `tbl_settings` during fresh installs and `install_database_table()`
- **Tests**: 7 new test files — `AppSettingsTest`, `DbStatementCacheTest`, `ThemeCallerCacheTest`, `SyncIntegrityHashesTest`, `SafeZipExtractTest`, `SanitizePostContentTest`, `TokenizerSelectorKeyTest`, `MessageLogGuardTest`

### Changed
- **`applyTablePrefix()`**: Replaced per-table `preg_quote()` loop with a single compiled alternation pattern sorted longest-first; pattern cached after first call
- **`ProtectedPostService`**: Delegates content sanitization to `sanitize_post_content()` instead of inline `voku\AntiXSS` calls
- **Rate limiter**: Uses IP-only bucket key with `hash_equals()` comparison; removed API key header bypass
- **`upload-photo.php`**: Re-encodes uploaded images through the GD/WebP library for polyglot-image defense; skips redundant `set_origin_photo()` when `fileinfo` extension is loaded
- **Post visibility dropdown**: Uses `data-change` HTMX attribute instead of inline `onchange` handler
- **CSP**: Added `script-src-attr 'none'` directive to block inline event handlers
- **`TranslationLoader`**: Creates cache directory if missing; checks writability before writing
- **`MessageLog::writeMessageToFile()`**: Added null/empty path guard and `@fopen()` warning suppression
- **`Whoops` error handler**: Added safety check before accessing `$_SERVER` keys
- **`remove-dir-recursive.php`**: Added guard to skip `chmod()` on already-permissive directories
- **Autoload**: New `SafeZipExtract` and `SanitizePostContent` aliases registered in alias map and utility loader
- **Composer**: `phpmetrics/phpmetrics` 2.10.0 → 2.11.0

### Fixed
- **Nginx config when permalinks disabled**: Added `location ~ ^/api/` block before the catch-all so API endpoints remain routable regardless of permalink setting
- **PHP 8.5 compatibility**: Updated 14 admin templates (`admin-layout`, `setup-db`, `install-template`, `edit-menu`, `all-downloads`, `install-plugin`, `privacy-policy-editor`, `language-list`, `translation-editor`, `remove-profile`), `PostController`, `ThemeController`, `TranslationDao`, `TranslationService`, `Util`, `medooin.php`, and `install.php` for PHP 8.5 deprecations
- **Autoload fallback**: Graceful fallback when a controller file is missing from the autoloader
- **`session_destroy()` guard**: Checks `session_status()` before calling `session_destroy()` to prevent warnings on already-destroyed sessions
- **Recursive directory removal**: Guards against non-directory entries and missing paths in `remove-dir-recursive.php`
- **`PluginService`**: Added `basename()` sanitization and directory traversal guard on plugin directory paths

### Removed
- **`PageCache` OOP class**: Deleted `src/lib/core/PageCache.php` and its autoload aliases; replaced by procedural `page-cache.php` functions with database-driven cache enable and TTL settings

### Security
- **`safe_zip_extract()`** defends against path traversal, symlink escapes, zip bombs, and null-byte injection in plugin/theme uploads
- **`sanitize_post_content()`** strips `style` attributes and `on*` event handlers from post HTML
- **Polyglot image defense**: Uploaded images re-encoded through GD/WebP library to neutralize embedded scripts
- **`hash_equals()`** used for rate-limiter token comparison to prevent timing attacks
- **IP-only bucket key** in rate limiter eliminates API key header bypass
- **`basename()` sanitization** in `PluginService` prevents directory traversal via crafted plugin paths
- **`script-src-attr 'none'`** CSP directive blocks inline JavaScript event handlers

### Deprecated
- None

### Notes
Feature release with a centralized settings cache, database-driven page cache admin UI, multiple security hardening utilities (`safe_zip_extract`, `sanitize_post_content`, polyglot image defense), performance optimizations (Db statement cache, `applyTablePrefix` single-pass regex, theme caller memoization), SRI hash synchronization, and full PHP 8.5 compatibility across all admin templates. The `PageCache` OOP class has been removed in favor of procedural functions with configurable cache enable and TTL. 59 files changed, 78 unique commits since v1.7.1.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.7.1
- **Changes since v1.7.1**: 78 commits

---

## [1.7.1] - 2026-08-14

### Added
- **`intervention-image-php84.patch`**: Patch file referenced by the composer `extra.patches` configuration was missing from the repository, breaking `composer install` on fresh checkouts (fatal error during patch application). The patch applies the PHP 8.4/8.5 deprecation fixes to `intervention/image` on install

### Fixed
- **intervention/image PHP 8.4/8.5 deprecations** actually applied:
  - `strtolower()` called with `null` for unset font `align`/`valign` (deprecated in PHP 8.5)
  - implicit float-to-int conversion in `BrightnessCommand::execute()` (`imagefilter()` brightness level)
- **`composer install` on fresh checkouts** now succeeds — the referenced patch file is versioned, restoring the CI pipeline (was failing on the v1.7.0 commit)

### Changed
- `APP_VERSION` bumped to **1.7.1**; developer/database schema guide version stamps updated accordingly

### Removed
- None

### Deprecated
- None

### Notes
Patch release. v1.7.0's scheduled-posting feature set was correct, but its composer patch file was never committed, so `composer install` failed on the v1.7.0 tag and in CI. This release adds the missing patch and bumps the version — v1.7.0 remains immutable as published.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.7.0
- **Changes since v1.7.0**: 1 commit

---

## [1.7.0] - 2026-08-14

### Added
- **Scheduled posting**: Write posts now, publish later. Posts can be saved with a future date and are promoted to `publish` automatically the moment their scheduled time arrives (on every request)
- **`ScheduledPostService`**: Dedicated service orchestrating scheduled publishing, backed by new promotion methods in `PostDao` (composite index on `post_status` + `post_date`)
- **Auto-scheduling**: Posts whose `post_date` is in the future are stored as `scheduled` automatically and flipped to `publish` when due
- **Scheduled status in admin**: New `Scheduled` option and status label in the post status dropdowns, plus a status badge in the admin post list
- **Writing settings page**: New `option-writing.php` admin page with a scheduled-posting enable toggle, `scheduled_post_enabled` setting, `updateWritingSetting` controller action, and `WRITING`/`WRITING_CONFIG` permission constants (granted to administrators)
- **Datetime/time picker**: Admin date fields now support full datetime (date + time) selection for scheduling
- **Migration & seeding**: `migrate-scheduling.php` migration script; scheduled-posting setting and writing i18n seeded during installation
- **Tests**: New suites covering `ScheduledPostService`, `PostApplicationService` auto-scheduling, `PostDao` scheduling, post validator scheduled status, and scheduled posting utilities

### Changed
- **Language admin translation keys** normalized to snake-case (`b9b4c4fe`, `f10deecb`) and writing translations added
- **`ConfigurationDao`** now owns setting sanitization (delegated from the controller)
- **`validate_date()`** accepts full datetime format for scheduled timestamps
- **Dependencies**: `phpstan/phpstan` 2.2.7 → 2.2.8, `squizlabs/php_codesniffer` 3.13.5 → 4.0.4
- **Composer**: `cweagans/composer-patches` added with an `intervention/image` PHP 8.4/8.5 compatibility patch; lock file resynchronized
- **Docs**: Developer guide search flow diagram refined; example credentials removed

### Fixed
- **intervention/image PHP 8.4/8.5 deprecations**: Implicit nullable parameters and `imagedestroy()` calls patched via `cweagans/composer-patches`
- **Utility loader generator** output aligned with the normalized format
- **Admin language form** actions stacked correctly on small screens

### Security
- **`phpcsstandards/phpcsutils`** updated to 1.2.3 to address CVE-2026-65954 (arbitrary code execution in dev tooling)

### Removed
- None

### Deprecated
- None

### Notes
Feature release centred on the scheduled-posting workflow — write posts ahead of time and let Scriptlog publish them automatically. Includes the new Writing settings page, datetime/time picking, scheduled status badges, an i18n key cleanup, and PHP 8.4/8.5 compatibility fixes for image handling. 45 commits since v1.6.1.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.6.1
- **Changes since v1.6.1**: 45 commits

---

## [1.6.1] - 2026-08-12

### Added
- **GDPR erasure test coverage**: Five new unit test files (`DaoErasureQueryTest`, `DataRequestErasureTest`, `DsarThrottleTest`, `TerminatorTest`, `UserErasureServiceTest`) covering account erasure queries, data-request erasure flows, and DSAR throttling
- **`ScriptlogOpenssl` core class**: Project-level subclass of `Laminas\Crypt\Symmetric\Openssl` declaring `$supportedAlgos`
- **Documentation**: PHPDoc for `LanguageDao` methods; developer guide sections for permalink-aware search routing and split theme-helper modules

### Changed
- **Code style normalization**: Admin controls, the installer, theme view models, and blog-theme templates reformatted to consistent brace/whitespace style (no behavioural change)
- **Documentation**: Developer guide and database schema guide version stamps updated to 1.6.1

### Fixed
- **PHP 8.2+ dynamic-property deprecation** in remember-me token encryption: `laminas-crypt` 3.8 (pinned for PHP 7.4 support) assigns `$supportedAlgos` dynamically; `ScriptlogOpenssl` declares the property explicitly (mirrors the upstream 3.9.0 fix), keeps encryption byte-for-byte identical, and leaves existing `tbl_user_token` rows and remember-me cookies valid
- **Admin privacy export**: output buffers are flushed before streaming the GDPR user-data JSON so the `Content-Disposition` header is emitted reliably

### Removed
- None

### Deprecated
- None

### Notes
Maintenance release following v1.6.0: PHP 8.2+ compatibility hardening for the authentication cookie path, GDPR/DSAR test coverage, documentation, and code-style housekeeping.

### Codename
**Maleo Senkawor** (retained) – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.6.0
- **Changes since v1.6.0**: 60 commits plus housekeeping and follow-up fixes

---

## [1.6.0] - 2026-08-11

### Added
- **Public REST API**: New HTTP API with API key authentication (`tbl_api_keys`), JSON responses, rate limiting, and a search endpoint. Controllers cover posts, comments, topics, pages, media, GDPR requests, languages, and translations. Includes `QueryApiController` (RFC 10008 `QUERY` method), `RateLimiter`, and `ApiHelper` URL resolution, wired to services and API DTOs
- **Admin command pattern**: `AdminActionRegistry` and `AdminActionCommand` interface with ~40 command classes (activate/deactivate/edit/delete/install/list/new for users, topics, themes, plugins, pages, media, posts, and comments); admin pages migrated to command-registry dispatch
- **Theme view models**: `ThemeViewModel` interface, `AbstractThemeViewModel`, and `PostViewModel`, `PageViewModel`, `ArchiveViewModel`, `MenuViewModel`, `SidebarViewModel` with a factory; `theme_escape_html()` and `front_service()` helper functions
- **Theme partial templates**: Post card, comments, post meta, and paginator partials; modular theme helper groups for i18n, navigation, posts, media, and comments
- **ProtectedPostService**: Dedicated service for password-protected post handling
- **Live search widget**: Blog search template with live-search behaviour and rebuilt minified script; total-count field in the search API response
- **Cookie consent versioning**: Consent records versioned with configurable lifetime; banner honours the consent version; `COOKIE_CONSENT_VERSION` constant to force re-consent on policy changes
- **GDPR enhancements**: New Data Retention admin page with configurable retention window and automatic cleanup; user account anonymization/erasure on data deletion requests; CSRF protection on data export/deletion forms; per-IP throttling for data subject access requests; data retention policy included in the installer privacy policy (Arabic, English, Chinese, French, Indonesian, Russian, Spanish)
- **Syntax highlighting**: Prism.js vendor assets and theme overrides for code blocks in the blog theme
- **PSR-4 autoloading**: DTOs, validators, and PSR-4 namespaces across core, DAO, controller, service, and model layers
- **PHP 8.4/8.5 compatibility**: Guards for session `sid` ini directives, `E_STRICT`, `imagedestroy()`, `finfo_close()`, `curl_close()`, and `register_globals` emulation
- **Explicit image loading attribute** support in post content
- **Documentation**: API documentation HTML, database schema guide, troubleshooting guide, HTMX theme developer guide, refreshed README
- **Unit tests**: 60+ new test files covering the API, admin commands, view models, theme helpers, consent versioning, DTOs, validators, and services

### Changed
- **FrontHelper** static facade deprecated in favour of `FrontService` and the `front_service()` helper
- **Admin pages** refactored from direct dispatch to the command registry
- **Authentication cookie handling** hardened
- **DAO layer**: `Dao::deleteRecord()` return types hardened; `PostDao` sort-column whitelist and topic helpers; query builders simplified
- **Theme templates** refactored to consume view models and partial templates
- **Rate limiting** counters namespaced separately for read and write operations
- **Translation caches** updated with search-widget and cookie-settings strings for ar, en, es, fr, id, ru, and zh
- **Dependencies**: catfan/medoo 2.4.0 → 2.5.0, voku/anti-xss → 4.1.44, vlucas/phpdotenv → 5.6.4, plus dev updates (phpstan, php-cs-fixer, phpmetrics)

### Fixed
- **Output escaping**: HTML-escaping flags hardened across installer, admin forms, sanitizer, syntax highlighter, pagination links, redirects, feed content, and post paragraph trimming
- **PHP 8.x compatibility** issues guarded (see Added)
- **Translation values**: `is_html` cast to int and translation values validated
- **Error handling**: `trigger_error()` replaced with `RuntimeException` where appropriate
- **Search/feed**: total comment count included in post feed queries; `pwd_hash` included in token lookup
- **Media**: void return types removed from `insert()`/`update()` for PHP compatibility

### Removed
- **CodeQL analysis workflow** and generated `api.html` documentation
- **Duplicate test files**: `DownloadHandlerTest` (identical to `DownloadUtilityTest`)

### Security
- **CSRF protection** added to GDPR data export and deletion forms
- **Per-IP rate limiting** on data subject access/erasure requests (5 requests / 15 minutes, fails open)
- **Output escaping hardening** across request-facing rendering paths
- **CI actions pinned** to full-length commit SHAs

### Deprecated
- **`FrontHelper`** static facade — use `front_service()` / `FrontService` instead

### Notes
Feature release centred on a public REST API, admin command architecture, theme view models, GDPR/privacy tooling, live search, and broad PHP 8.4/8.5 compatibility hardening. 346 commits since v1.5.1.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.5.1
- **Changes since v1.5.1**: 346 commits

---

## [1.5.1] - 2026-07-10

### Added
- **Unit tests**: 11 new test files covering recent type safety, filter validation, and error handling fixes — `DaoFilteringIdTest` (11 tests), `PostServiceNewMethodsTest` (9 tests), `PostModelQueryTest` (8 tests), `MediaDaoBugFixesTest` (6 tests), `FormSecurityFunctionsTest` (13 tests), `FunctionsThemeTest` (11 tests), `PageControllerTest` (7 tests), `HumanLoginValidateTest` (8 tests), `UploadPhotoFunctionTest` (7 tests), `PostDaoDeleteRecordTest` (6 tests), `PostControllerConstructorTest` (10 tests)

### Fixed
- **Dao::filteringId()**: Now throws `InvalidArgumentException` instead of `DbException`; returns `int` for `'sql'` type with positive integer validation
- **PostDao::updatePost()**: Added explicit `null` third parameter to `deleteRecord()` call
- **MediaDao::findMediaBlog()**: Fixed return type from boolean `true` to `null` for empty results
- **MediaDao::imageUploadHandler()**: Added null check on `$data_media` before array access
- **PostModel**: Migrated all JOINs from `INNER JOIN` to `LEFT JOIN` for `tbl_media`; moved media filter conditions from WHERE to ON clause; fixed `tbl_user` → `tbl_users` in `getPostByAuthor()`
- **PostService::setPostContent()**: Added `$skipPurify` parameter to bypass HTMLPurifier for encrypted content
- **form-security.php::check_form_request()**: Added `$alwaysAllowed` fields (`csrfToken`, `postFormSubmit`, `MAX_FILE_SIZE`) that skip whitelist validation
- **human-login.php::validate_login_context()**: Expanded whitelist with `csrf`, `remember` fields
- **upload-photo.php::upload_photo()**: Skip `set_origin_photo()` when `fileinfo` extension is loaded (file already moved by `set_webp_origin`)
- **PostController**: Refactored constructor to accept `TopicDao` and `MediaDao`; delegated image handling to `PostService`; expanded payload whitelist with `post_password`, `post_locale`, `post_tags`
- **PageController**: Added `post_modified` to `check_form_request()` whitelist in `insert()` and `update()`
- **admin/posts.php**: Updated `PostController` instantiation with 3 constructor arguments
- **Theme functions**: Added `filter_var()` validation to `link_tag()` and `link_topic()`; added ID validation to `retrieve_detail_post()`; added `get_post_thumbnail()` function with fallback image
- **single.php**: Added 404 validation when post not found; added default value initialization for all template variables; restructured protected post content processing with proper `isset()` guards

### Changed
- **PostController**: Refactored `insert()` and `update()` to use injected DAOs instead of creating new instances; removed `handlePostImage()`, `handleDefaultImage()`, `handleUploadedImage()` (moved to PostService)
- **PostService**: Added `processPostImage()`, `processDefaultImage()`, `processUploadedImage()` methods orchestrating image handling logic

### Chore
- Updated translation cache files and exception log

### Notes
Patch release focused on type safety hardening, input validation, and error handling improvements across DAO, Service, Controller, and Model layers. 11 new test files (94+ tests) added to cover all recent changes. 33 commits since v1.5.0.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.5.0
- **Changes since v1.5.0**: 33 commits

---

## [1.5.0] - 2026-07-09

### Added
- **IIS web.config generation**: New `write-web-config.php` utility for Microsoft IIS `web.config` rewrite rules (NGINX-style)
- **`FrontHelper` class**: Static delegation layer providing convenient access to FrontService methods (e.g., `FrontHelper::getPosts()`, `FrontHelper::getPages()`)
- **IIS detection**: Microsoft IIS server detection added to `detect-web-server.php`
- **Installer IIS note**: IIS configuration guidance displayed in the installation wizard (`setup.php`, `finish.php`)
- **Permalink IIS support**: IIS `web.config` option added to the permalink configuration dropdown
- **Unit tests**: 6 new test files — `WebServerDetectionTest` (12 tests), `NginxConfigWriterTest` (20 tests), `WebConfigWriterTest` (13 tests), `ThemeMetaTest`, `LogErrorTest`, and 7 handler test files (Archive/Blog/Category/Home/Page/Privacy/Post/Tag handlers)

### Changed
- **FrontService**: Refactored to use standalone database queries instead of delegating to FrontHelper; public interface now accessible via FrontHelper static methods
- **DAO layer**: SQL injection prevention and return type hints added to `PostDao`, `PageDao`, `PageService`, `PostService`
- **Handler classes**: PHPDoc blocks added and return type consistency improved across all front-end request handlers
- **LogError**: Added return type hint and return value to `setStatusCode()`
- **Installer**: Batch insert optimization and debug logging removal in setup wizard
- **Translation cache**: Updated `en.json` and `es.json`

### Removed
- **Development themes**: Removed unused theme files
- **Duplicate test files**: Removed 4 redundant test files — `AdditionalUtilityFunctionsTest.php`, `UserDaoTest.php`, `PostDaoMethodIntegrationTest.php`, `TopicDaoTest.php` (1686 lines)

### Tests
- **New test suites**: 6 new test files — WebServerDetectionTest (12 tests), NginxConfigWriterTest (20 tests), WebConfigWriterTest (13 tests), ThemeMetaTest, LogErrorTest, handler tests (7 files covering all front-end request handlers)
- **FrontServiceTest**: Expanded to cover all autonomous method implementations
- **Test cleanup**: 4 duplicate test files removed; bootstrap updated with `SERVER_NAME` and `PHP_SELF` constants for direct_page support

### Notes
Feature release focused on IIS web server support, FrontService delegation layer, expanded test coverage (45+ new tests), and code quality improvements across DAO and handler layers. Redundant test files consolidated.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.4.0
- **Changes since v1.4.0**: 21 commits

---

## [1.4.0] - 2026-07-06

### Added
- **`ThemeRendererInterface`**: New interface for theme rendering with constructor dependency injection
- **`ThemeResolutionException`**: New exception class with factory methods for common failure modes
- **`IServiceThrowable` interface**: Replaces deprecated `IEventThrowable`; extends `IThrowable` for consistent service-layer exception handling
- **Unit tests**: 3 new test files (`IServiceThrowableTest`, `ThemeRendererInterfaceTest`, `ThemeResolutionExceptionTest`) — 4 tests

### Changed
- **ThemeRenderer**: Refactored to implement `ThemeRendererInterface` with constructor injection, documented public API, and improved theme directory resolution
- **Core library classes**: Refactored Bootstrap, Dispatcher, HandleRequest, ApiRouter, Authentication, CSRFGuard, and other core classes with improved type safety, modular private methods, and code quality
- **All controllers**: Refactored PostController, UserController, MediaController, MenuController, PageController, PluginController, ThemeController, ReplyController, DownloadAdminController, and all API controllers with improved type safety
- **DAO layer**: Updated PostDao, PageDao, PluginDao, UserTokenDao, TopicDao, ThemeDao, MenuDao, PostTopicDao with improved type safety
- **Service layer**: Updated PostService, PageService, UserService, MigrationService, MediaService, PluginService, TranslationService, and other services
- **Theme templates**: Updated header, footer, download, and functions templates with deferred CSS loading for performance
- **Admin UI templates**: Updated all admin templates with security improvements
- **Installation wizard**: Updated `setup-db.php` and `finish.php` with improved setup logic
- **Autoloader**: Updated with new class mappings for new interfaces and classes
- **Utility files**: Updated with improved security and type safety
- **Dependencies**: Updated `composer.json` (added explicit PHP extension requirements: `ext-json`, `ext-mbstring`, `ext-pdo`, `ext-fileinfo`, `ext-openssl`, `ext-gd`; removed `guzzlehttp/psr7`); updated `composer.lock`

### Fixed
- **Test fixes**: Fixed failing tests for Bootstrap property rename, NumberCpus code changes, PerformanceOptimization CSS deferral, and ThemeRenderer refactor

### Removed
- **`IEventThrowable`**: Deprecated interface removed, replaced by `IServiceThrowable`
- **Avatar images**: Removed unused avatar images from admin assets (`avatar.png`, `avatar04.png`, `avatar2.png`, `avatar3.png`, `avatar5.png`, `boxed-bg.png`, `default-150x150.png`, `default-50x50.gif`, `icons.png`)
- **`$config` global**: Removed unused `$config = array()` from `common.php`
- **`start-session-on-site.php`**: Removed unused utility

### Style
- **Code formatting**: Array bracket alignment fix in `utility-loader.php`

### Docs
- **`src/readme.html`**: Synced with README.md (reduced from 285 lines)

### Security
- **Utility files**: Updated with improved security and type safety across utility functions

### Tests
- **New test suites**: 3 new test files for `IServiceThrowable`, `ThemeRendererInterface`, `ThemeResolutionException`
- **Test fixes**: Updated BootstrapTest, NumberCpusTest, PerformanceOptimizationTest, ThemeRendererTest for compatibility with refactored code

### Notes
Maintenance release focused on code quality improvements across the entire codebase — refactoring core library classes with new interfaces, improved type safety, deferred CSS loading for performance, updated dependencies, and expanded test coverage. All unit tests passing.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.3.1
- **Changes since v1.3.1**: 12 commits

---

## [1.3.1] - 2026-07-02

### Fixed
- **`I18nManager` magic methods**: Added `__unserialize()` method to `I18nManager` singleton to align with PHP 8.5 deprecation of `__wakeup` and prevent serialization bypasses.

### Notes
Patch release addressing PHP 8.5 magic method deprecation and hardening singleton serialization.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.3.0
- **Changes since v1.3.0**: 8 commits

---

## [1.3.0] - 2026-07-01

### Added
- **`referrer_policy()` function**: New security header function for Referrer-Policy configuration
- **`permissions_policy()` function**: New security header function for Permissions-Policy configuration
- **Security headers to API entry point**: X-Frame-Options, X-Content-Type-Options, X-XSS-Protection, Referrer-Policy, and Permissions-Policy headers integrated into `api/index.php`
- **Bootstrap security header integration**: `referrer_policy` and `permissions_policy` wired into `Bootstrap::applySecurity()`
- **CSRF protection for API write endpoints**: `validateCsrfForWrite()` and `generateCsrfToken()` methods in `ApiAuth`
- **CSRF validation in API controllers**: Integrated CSRF validation into MediaApiController and other API controllers
- **`create_encoded_key()` hardening**: Defuse cipher key derivation with `_try_decrypt()` helper for multi-path backward-compatible decryption
- **Controller test suite**: 5 new test files (PostController, UserController, CommentController, MediaController, TopicController) — 34 tests
- **Core class test suite**: 6 new test files (SessionMaker, Paginator, Sanitize, DbFactory, Dispatcher, View) — 65 tests
- **phpunit.xml suite directories**: Added Controller Tests and Core Tests directories to the PHPUnit configuration

### Changed
- **Password hashing**: Upgraded from md5 to sha256 in `protect_post()` and `setPassPhrase()` for stronger hashing
- **CSP hardening**: Removed `unsafe-eval` from Content-Security-Policy; added Report-Only header for migration monitoring
- **Dynamic tests badge**: Replaced static badge with dynamic GitHub Actions badge in README

### Fixed
- **Test infrastructure**: `Registry::set('dbc')` added for Dao, MediaDao, Authentication constructors in integration tests
- **Locale column length**: Shortened `lang_code` from VARCHAR(20) to VARCHAR(10) to match schema
- **Unique locale collision**: Fixed via counter in test data setup
- **`is_html` cast**: Cast to integer 0 instead of boolean false in translation tests
- **DownloadUtilityTest race condition**: Resolved `time() + 1` race condition in data provider
- **DownloadCreateLinkTest paths**: Corrected file paths for `src/` directory structure
- **Theme auto-activate test**: Deactivate all themes first to ensure clean state
- **Removed stale tests**: Removed tests for non-existent `setCredential()` method and `crendential` property
- **Translation insert transaction**: Wrapped translation insert in transaction in setup-db; added hard lock detection for fully installed databases
- **`generate_request()` null safety**: Removed redundant `isset($data) &&` before `array_key_exists()` calls

### Style
- **Code formatting**: Cleanup across service layer, utility loader, core classes, admin utilities, import files, and PostController
- **Utility loader**: Fixed blank line after opening PHP tag and array bracket alignment

### Docs
- **README**: Updated Tests badge to reflect 1240 passed; documentation updates
- **DEVELOPER_GUIDE.md**: Updated version to v1.2.3; documentation updates
- **TESTING_GUIDE.md**: Updated to v1.2.0 with 1240 tests, 2584 assertions, database setup fixes

### Tests
- **Security headers**: Tests for `referrer_policy()`, `permissions_policy()`, secure HTTP headers (CSP, Report-Only)
- **API auth CSRF**: Unit tests for `validateCsrfForWrite()`, `hasApiOrBearerAuth()`, `generateCsrfToken()` — additional test cases
- **Encrypt-decrypt**: Tests for `create_encoded_key()`, `_try_decrypt()`, multi-path backward-compatible decryption
- **Password hashing**: Verification that `PostService::setPassPhrase()` uses sha256 instead of md5
- **Controller tests**: 8 PostController, 8 UserController, 6 CommentController, 6 MediaController, 6 TopicController tests
- **Core class tests**: 8 SessionMaker, 8 Paginator, 15 Sanitize, 4 DbFactory, 6 Dispatcher, 6 View tests
- **HTTP headers test**: Rewritten using subprocess instead of `runInSeparateProcess`

### Security
- **Password hashing**: Upgraded from md5 to sha256 for protected post passwords
- **CSP hardening**: Removed `unsafe-eval` from Content-Security-Policy
- **Security headers**: X-Frame-Options, X-Content-Type-Options, X-XSS-Protection, Referrer-Policy, Permissions-Policy added to API
- **API CSRF protection**: CSRF validation for API write endpoints

### Notes
Feature release with security hardening (CSRF API protection, CSP hardening, password hashing upgrade, security headers), expanded test suite (+99 tests across controllers and core classes), and code quality improvements. All unit tests passing (950 tests, 2031 assertions).

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.2.3
- **Changes since v1.2.3**: 50 commits

---

## [1.2.3] - 2026-06-26

### Added
- **`check_session_dir()` function**: New installer requirements check for sessions directory writability
- **Sessions directory check**: Added to installer requirements UI for user visibility during setup
- **`.gitkeep` and `index.html`**: Protect `public/files/cache/sessions/` directory from directory listing

### Changed
- **`resolve_session_save_path()`**: Added chmod fallback logic to attempt permission recovery when sessions directory exists but is not writable, with fallback to `sys_get_temp_dir()`

### Fixed
- **Session initialization**: Used `resolve_session_save_path()` in both Bootstrap and API session init to ensure consistent session storage location
- **PHP 7.4 backwards compatibility**: Removed mixed return type declarations that caused fatal errors on PHP 7.4
- **`number_cpus()` mac branch**: Removed redundant `is_resource` guard and replaced `false` comparison with `is_resource` for `popen()` in all branches

### Security
- **Sessions directory protection**: Added `index.html` to prevent directory listing of session files

### Tests
- **Bootstrap tests**: Added tests for `\Throwable` catch and `instanceof PDO` guard in theme renderer
- **`number_cpus()` tests**: Comprehensive unit tests covering Linux, Windows, and Mac branches
- **`generate_request` and `sanitize_urls` tests**: Full coverage for request generation and URL sanitization
- **`db-mysqli` function tests**: Unit tests with `is_table_exists` guard coverage

### Removed
- **Stale translation caches**: Cleared stale `en.json` and `es.json` for clean regeneration

### Notes
Maintenance release focused on session path reliability, PHP 7.4 compatibility, expanded test coverage, and installer hardening. All unit tests passing (829 tests, 1854 assertions).

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.2.2
- **Changes since v1.2.2**: 24 commits

---

## [1.2.2] - 2026-06-25

### Added
- **Local placeholder SVG image**: Replaced external placeholder URLs with a local `placeholder.svg` asset across all blog templates (archive, category, tag, blog, single, page, home)
- **THEME_DEVELOPER_GUIDE.md**: Comprehensive standalone theme reference documentation
- **Language indicator widget**: i18n sidebar locale bootstrap with ARIA attributes for accessibility
- **Extended locale support**: `lang_available` now includes Arabic, Chinese, French, Russian, Spanish, and Indonesian during installation
- **SidebarNavigationTest**: Unit tests for admin sidebar navigation
- **MIT license file**: Added `LICENSE` file to the blog theme

### Changed
- **Utility loader ordering**: `sanitize-urls.php` now loads before `generate-request.php` project-wide to resolve dependency ordering across multiple load paths
- **Translation caches**: English, Spanish, and Indonesian translation caches restructured, expanded, and streamlined with full key-value pairs
- **RELEASE_GUIDE.md**: Overhauled with Packagist version immutability guidance
- **Theme cookie expiry**: Reduced from 365 to 30 days

### Fixed
- **ThemeRenderer DB guard**: Multiple hardening passes — replaced empty/null checks with `instanceof \PDO` type check, caught `\Throwable` instead of `Exception`, removed redundant guard conditions
- **`is_table_exists` redeclaration**: Wrapped in `function_exists()` guard to prevent fatal errors when the function is loaded multiple times
- **`generate-request.php` require ordering**: Moved `require_once` before function declaration to comply with PHP best practices
- **Session initialization**: Reordered session start before authenticator include to prevent `headers_sent` errors
- **Front controller**: Added `ob_start()` for proper output buffering
- **Theme fallback**: Added directory fallback when `header.php` not found in active theme
- **Comment endpoint**: Fixed `fetch-comments.php` to use dynamic `site_url`
- **Copyright year**: Corrected start year from 2021 to 2018
- **Void return types**: Removed incorrect `void` return type from `install_i18n_data` and `convert_memory_used`
- **Error suppression**: Suppressed `file_put_contents`/`file_get_contents` warnings with `@` operator
- **ScriptlogCryptonizeException**: Skip error logging for expected encryption exceptions in decrypt method
- **Dependabot config**: Corrected target-branch and directory; updated CodeQL action versions
- **Autoloader path**: Fixed composer autoload and PHPUnit paths for `lib/vendor` structure
- **Bootstrap error handling**: Improved exception handling and SQL query logging in core Bootstrap
- **Install system**: Improved error handling, DB connection validation, and security hardening in installation wizard

### Security
- **SRI integrity hashes**: Added Subresource Integrity hashes to all CSS and JavaScript assets; removed legacy IE tweaks
- **Frontend JS hardening**: Validated cookie values and anchor targets in `front.js`
- **XSS prevention**: Sanitized Summernote databasic and specialchars plugins
- **Download identifier sanitization**: Sanitized download identifiers with `preg_replace` to prevent injection attacks
- **Prepared statements**: Migrated previous/next post queries to prepared statements; escaped permalink in `format_topics`
- **CVE-2026-55766**: Updated `guzzlehttp/psr7` to 2.12.1 to fix CRLF injection vulnerability
- **Colour select sanitization**: Sanitized colour select input in admin `front.js`
- **CodeQL scanning**: Added PHP to CodeQL analysis targets

### Removed
- **`restoblog` and `tastybites` themes**: Removed from repository (not yet production-ready)
- **Redundant `echo`**: Removed extraneous `echo` before `sidebar_navigation()` call
- **Stale translation caches**: Cleared stale `en.json` and `es.json` caches for clean regeneration

### Refactored
- **External dependency removal**: Replaced all external placeholder image URLs with local `placeholder.svg` across archive, category, tag, blog, single, page, and home templates
- **AJAX error handling**: Simplified error handling in comment submission and search functionality

### Style
- **Install wizard responsiveness**: Added mobile breakpoint styles to install wizard CSS

### Notes
Security-focused release with 10+ vulnerability fixes, comprehensive utility loader stabilization, i18n expansion, and removal of external image dependencies. All unit tests passing (764 tests, 1753 assertions).

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.2.1
- **Changes since v1.2.1**: 79 commits

---

## [1.2.1] - 2026-06-16

### Added
- **CSS design tokens**: Custom properties for colors, spacing, and typography in the blog theme
- **Dark mode support**: Full theme support via `prefers-color-scheme: dark` media query
- **Responsive improvements**: Enhanced layout adaptability for mobile, tablet, and desktop viewports

### Changed
- Blog theme templates: replaced `<main>` with `<div>` for semantic consistency across 8 templates (archive, archives, blog, category, page, single, tag, homepage)
- Improved header navigation with better layout and accessibility
- Enhanced footer template layout
- Updated homepage template
- Minified `style.sea.css` asset
- Updated test bootstrap and file paths to match project structure

### Fixed
- PHPUnit binary path corrected from `vendor/bin/phpunit` to `lib/vendor/bin/phpunit` in CI workflow
- Added `workflow_dispatch` trigger to CI workflow for manual test runs
- Fixed stale tastybites theme test files (theme was previously removed)
- Corrected test file paths from `../../lib/` to `../../src/lib/` project-wide

### Removed
- Stale test files for deleted `tastybites` theme (4 files)

### Notes
Minor release focused on theme modernization with CSS design tokens, dark mode support, responsive improvements, and CI/test infrastructure cleanup. This version re-releases the same content as v1.2.0 under a new tag to avoid the upstream tag mutation lock on Packagist.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.1.0
- **Changes since v1.1.0**: 18 commits

---

## [1.2.0] - 2026-06-16

### Added
- **CSS design tokens**: Custom properties for colors, spacing, and typography in the blog theme
- **Dark mode support**: Full theme support via `prefers-color-scheme: dark` media query
- **Responsive improvements**: Enhanced layout adaptability for mobile, tablet, and desktop viewports

### Changed
- Blog theme templates: replaced `<main>` with `<div>` for semantic consistency across 8 templates (archive, archives, blog, category, page, single, tag, homepage)
- Improved header navigation with better layout and accessibility
- Enhanced footer template layout
- Updated homepage template
- Minified `style.sea.css` asset
- Updated test bootstrap and file paths to match project structure

### Fixed
- PHPUnit binary path corrected from `vendor/bin/phpunit` to `lib/vendor/bin/phpunit` in CI workflow
- Added `workflow_dispatch` trigger to CI workflow for manual test runs
- Fixed stale tastybites theme test files (theme was previously removed)
- Corrected test file paths from `../../lib/` to `../../src/lib/` project-wide

### Removed
- Stale test files for deleted `tastybites` theme (4 files)

### Notes
Minor release focused on theme modernization with CSS design tokens, dark mode support, responsive improvements, and CI/test infrastructure cleanup. This tag and v1.2.1 point to the same commit (`556ca6219`); v1.2.1 re-released identical content under a new tag to avoid the upstream tag mutation lock on Packagist.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.1.0
- **Changes since v1.1.0**: 18 commits

---

## [1.1.0] - 2026-06-13

### Added
- **Handler system**: New front-end request handling pipeline with dedicated handlers for each content type (`ArchiveHandler`, `BlogHandler`, `CategoryHandler`, `DownloadHandler`, `FrontRequestHandler`, `HomeHandler`, `PageHandler`, `PostHandler`, `PrivacyHandler`, `TagHandler`) and a central `HandlerRegistry`
- **FrontService**: New service layer for front-end content retrieval and rendering
- **ThemeRenderer**: New core class for theme rendering
- **CSRF/XSS protection**: Comprehensive protection added across all admin UI templates (comments, downloads, export, import, media library, pages, plugins, posts, privacy, settings, users)
- **Blog theme improvements**: Enhanced header navigation, footer layout, single post view, download handling, sidebar, and 404 page
- **Bootstrap hardening**: Improved error handling, null safety, and graceful failure when database credentials are missing
- **Session management**: Enhanced `SessionMaker` with improved session handling and security
- **Dispatcher refactoring**: URL routing and content validation improvements with canonical URL enforcement
- **FrontHelper enhancements**: Improved front-end content retrieval methods
- **HandleRequest upgrades**: Comprehensive query string handling and 404 management
- **Test suite expansion**: 25+ new test files covering handlers, services, download features, integration tests, and smoke tests
- **Test infrastructure**: New `tests/core/`, `tests/smoke/`, and `tests/unit/handlers/` test directories
- **Psalm static analysis**: Configuration files (`psalm.xml`, `psalm-baseline.xml`, `psalm-autoload.php`) for improved code quality enforcement

### Changed
- Updated `composer.json` and `composer.lock` dependencies
- Revamped blog theme files (`404.php`, `footer.php`, `functions.php`, `header.php`, `home.php`, `sidebar.php`, `download_file.php`, `load-comment.min.js`)
- Updated all admin UI templates with modernized markup and security hardening
- Updated all controllers, DAOs, services, and utility functions for PHP 8.x compatibility
- Updated `Bootstrap.php`, `Dispatcher.php`, `HandleRequest.php`, `FrontHelper.php`, `SessionMaker.php` with significant improvements
- Enhanced `DbMySQLi.php` for PDO/mysqli compatibility
- Updated documentation files

### Fixed
- Resolved PHP 8.x compatibility issues across the codebase
- Fixed null safety in utility functions and controllers
- Fixed PDO/mysqli compatibility in database access layer
- Corrected argument order in configuration write function
- Fixed table prefix handling in Medoo integration
- Resolved various edge cases in post editing and protected post handling
- Fixed `total_comment()` null safety in `single.php` to prevent array access on falsy return
- Removed empty `load_more_comments()` function stub from blog theme `functions.php`
- **Test infrastructure**: Corrected 30+ test file paths from `../../lib/` to `../../src/lib/` to match project structure
- **CI workflow**: Fixed `phpunit` binary path from `vendor/bin/phpunit` to `lib/vendor/bin/phpunit` and added `workflow_dispatch` trigger
- Removed stale tastybites theme test files (theme was previously removed)
- Fixed `InstallationTest.php`, `DownloadHandlerTest.php`, `ConfigFileGenerationTest.php`, `OpenApiSpecVerificationTest.php` test logic
- Updated `.gitignore` to exclude `lib/vendor/` directory

### Removed
- Unused CSS from blog theme (`custom.css` trimmed by 269 lines)
- Deprecated code and unused utility files
- Stale test files for deleted `tastybites` theme (4 files)

### Notes
Minor release introducing a new handler-based front-end architecture, comprehensive CSRF/XSS protection, significant test suite expansion, theme improvements, test infrastructure fixes, and numerous stability improvements across the entire codebase.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia. This remarkable bird, known for its distinctive bony casque and unique reproductive strategy, is one of the world's most fascinating creatures. Maleos are monogamous pairs that dig deep pits in which a single egg is laid—incubated by geothermal heat at inland forested sites or by the sun at beach nesting grounds. The chicks hatch fully feathered and immediately fly into the forest, independent from birth. With population declined by over 90% since the 1950s and fewer than 10,000 individuals remaining, the maleo is listed as Critically Endangered on the IUCN Red List and protected under CITES Appendix I. Major threats include over-harvesting of eggs, habitat destruction, and predation by introduced species. Conservation efforts by the Wildlife Conservation Society (WCS) Indonesia and the Alliance for Tompotika Conservation have released over 10,000 chicks into the wild since 2001, working to protect nesting grounds and establish semi-natural hatcheries.

### Comparison
- **Previous release**: v1.0.8
- **Changes since v1.0.8**: 300 commits

---

## [1.0.8] - 2026-05-14

### Fixed
- Fixed terms-of-use link path in signup form (`src/admin/signup.php`)
- Changed recommended permissions from `777` to `755` for `public/cache/` and `public/log/` directories (`README.md`, `src/docs/DEVELOPER_GUIDE.md`)

### Notes
Patch release fixing the terms-of-use link URL and hardening directory permissions.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.0.7
- **Changes since v1.0.7**: 4 commits

---

## [1.0.7] - 2026-05-02

### Changed
- Revamped `src/public/themes/blog/single.php`
- Revamped `src/public/themes/blog/footer.php`
- Revamped `src/public/themes/blog/assets/js/load-comment.js` and minified version
- Updated `src/docs/DEVELOPER_GUIDE.md`

### Fixed
- Fixed `src/lib/model/TopicModel.php` to handle updated categories in both protected and public posts
- Fixed `src/lib/dao/PostDao.php` to accommodate unchanged password in a protected post when edited
- Fixed bug in update method when a protected post was edited without changing the password

### Added
- Updated PHP docs in `src/lib/utility/generate-filename.php`

### Removed
- Removed unused `src/api/media-upload.php`

### Notes
Patch release addressing blog theme improvements, post editing bug fixes, and documentation updates.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.0.6
- **Changes since v1.0.6**: 10 commits

---
## [1.0.6] - 2026-05-01

### Changed
- Revamped blog theme files (`functions.php`, `download.php`, `download_file.php`)
- Revamped `src/lib/utility/import-wordpress.php`
- Revamped `src/lib/utility/download-settings.php`
- Revamped `src/lib/utility/admin-tag-title.php`
- Updated blog theme CSS assets (`custom.css`, `custom.min.css`)
- Updated `src/lib/utility-loader.php`

### Fixed
- Updated Laminas Crypt API usage in ScriptlogCryptonize (BlockCipher factory pattern)
- Added missing `$strong` variable in random_bytes fallback
- Resolved PHP 8.x compatibility issues in import-wordpress and app-info
- Cleaned up deprecated `libxml_disable_entity_loader` references
- Cleaned up `.gitignore` by removing `.plan` entry

### Notes
Maintenance release focusing on PHP 8.x compatibility fixes, code cleanup, and blog theme improvements.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.0.5
- **Changes since v1.0.5**: 21 commits

---

## [1.0.5] - 2026-04-28

### Added
- Menu and template management features with HATEOAS API support

### Changed
- Revamped `src/lib/utility/upload-theme.php`
- Revamped `src/lib/utility/permalinks.php`
- Updated libxml entity loading for PHP 8.1+ compatibility
- Added tmp/minify.php configuration
- Updated `tests/unit/ThemeUploadTest.php`

### Fixed
- Corrected test paths from lib/utility to src/lib/utility
- Set APP_URL environment variable for CI tests
- Create config.php for CI before running tests
- Suppress deprecated libxml warnings in PHP 8.1+
- Resolved deprecated libxml_disable_entity_loader issue

### Removed
- Unused `comment.php` from blog theme
- Unused pictures from codebase

### Notes
Patch release addressing PHP 8.1+ compatibility, CI workflow improvements, and new menu/template management features.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.0.4
- **Changes since v1.0.4**: 13 commits

---

## [1.0.4] - 2026-04-22

### Added
- OpenAPI specification verification tests (34 new tests)
- LanguageSwitcherTest for i18n functionality
- NavigationI18nTest for permalink URL generation

### Changed
- Extended API HATEOAS with new endpoints (GDPR, languages, translations, media)
- Updated OpenAPI specs (src/docs/)

### Fixed
- 530 unit tests now passing
- Test path corrections (lib -> src/lib structure)
- ApiHateoas config path to src/config.php
- ImageDisplayTest utility-loader path
- TranslationLoaderTest cache expiry flaky test

### Removed
- storage/keys from repo tracking
- tests/COVERAGE.md artifact

### Notes
Hotfix release focusing on test infrastructure improvements and path corrections.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.0.3
- **Changes since v1.0.3**: 23 commits

---

## [1.0.3] - 2026-04-13

### Added
- 40 unit tests for UtilityLoader class
- OpenAPI specification files for Blogware RESTful API
- Enhanced i18n implementation for admin panel

### Changed
- Enhanced i18N implementation for admin panel
- Updated documentation

### Fixed
- **Security**: Fixed CSP blocking legitimate resources
- **Encryption**: Fixed "Invalid ciphertext: HMAC verification failed" error
- **i18n**: Fixed language switcher not working
- **i18n**: Fixed sidebar menu not reflecting language changes
- **Admin**: Fixed link to privacy-policy page
- **Bug**: Fixed i18N feature bug
- **Bug**: Fixed undefined `load_core_utilities` error
- **Bug**: Fixed undefined `get_table_prefix` error

### Removed
- `.lts` directory containing sensitive keys
- PHPUnit result cache from git tracking

### Details
This patch release addresses bug fixes and reliability improvements across the framework.

### Codename
**Maleo Senkawor** - Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi and Buton Island, Indonesia. This remarkable bird, known for its distinctive bony casque and unique reproductive strategy, is one of the world's most fascinating creatures. Maleos are monogamous pairs that dig deep pits in which a single egg is laid—incubated by geothermal heat at inland forested sites or by the sun at beach nesting grounds. The chicks hatch fully feathered and immediately fly into the forest, independent from birth. With population declined by over 90% since the 1950s and fewer than 10,000 individuals remaining, the maleo is listed as Critically Endangered on the IUCN Red List and protected under CITES Appendix I. Major threats include over-harvesting of eggs, habitat destruction, and predation by introduced species. Conservation efforts by the Wildlife Conservation Society (WCS) Indonesia and the Alliance for Tompotika Conservation have released over 10,000 chicks into the wild since 2001, working to protect nesting grounds and establish semi-natural hatcheries.

### Comparison
- **Previous release**: v1.0.2
- **Changes since v1.0.2**: 21 commits

---

## [1.0.2] - 2026-04-10

### Changed
- Updated utility loader generator to prevent function redeclaration errors
- Improved Bootstrap reliability

### Fixed
- **Bootstrap**: Database connection fails gracefully when credentials are missing or invalid
- **Bootstrap**: DAOs and services only instantiate when a valid database connection exists
- **Bootstrap**: Added null coalescing operators for array keys that may not exist
- **Bootstrap**: Added guards to prevent session operations in CLI/header-sent scenarios
- **Bootstrap**: Made `applySecurity()` resilient to utility function errors
- **Utility Loader**: Fixed duplicate function declaration error for `load_core_utilities()`

### Added
- 43 unit tests for Bootstrap class (89 assertions)
- Updated test bootstrap to properly load critical utility functions

### Notes
This patch release addresses several reliability and robustness issues in the Bootstrap process and utility loader.

### Codename
**Maleo Senkawor** – Honoring *Macrocephalon maleo*, the critically endangered megapode endemic to Sulawesi, Indonesia.

### Comparison
- **Previous release**: v1.0.1
- **Changes since v1.0.1**: 13 commits

---

## [1.0.1] - 2026-04-09

### Added
- Standard visual identity (scriptlog mascot assets)

### Changed
- Updated DEVELOPER GUIDE documentation
- Updated general documentation

### Fixed
- **Security**: Resolved all Dependabot-detected vulnerabilities
- **Quality**: Removed unnecessary files from the codebase

### Notes
This patch addresses security vulnerabilities detected by Dependabot and removes unnecessary files to improve codebase quality. It also includes documentation updates and adds standard visual identity assets.

### Comparison
- **Previous release**: v1.0.0
- **Changes since v1.0.0**: 4 commits

---

## [1.0.0] - 2026-04-09

### Added
- Initial stable release of Scriptlog
- Complete PHP library with modern architecture
- Support for MVC, database, validation, encryption, and more

---

## Version History

| Version | Date | Status |
|---------|------|--------|
| 1.16.1 | 2026-12-15 | Stable |
| 1.16.0 | 2026-12-15 | Stable |
| 1.15.1 | 2026-12-08 | Stable |
| 1.15.0 | 2026-12-07 | Stable |
| 1.14.2 | 2026-12-04 | Stable |
| 1.14.1 | 2026-12-04 | Stable |
| 1.14.0 | 2026-12-04 | Stable |
| 1.13.1 | 2026-11-20 | Stable |
| 1.13.0 | 2026-11-20 | Stable |
| 1.12.0 | 2026-11-09 | Stable |
| 1.11.0 | 2026-11-04 | Stable |
| 1.10.1 | 2026-10-31 | Stable |
| 1.10.0 | 2026-10-31 | Stable |
| 1.9.1 | 2026-10-16 | Stable |
| 1.9.0 | 2026-10-12 | Stable |
| 1.8.3 | 2026-09-27 | Stable |
| 1.8.2 | 2026-09-27 | Stable |
| 1.8.1 | 2026-08-31 | Stable |
| 1.8.0 | 2026-08-19 | Stable |
| 1.7.1 | 2026-08-14 | Stable |
| 1.7.0 | 2026-08-14 | Stable |
| 1.6.1 | 2026-08-12 | Stable |
| 1.6.0 | 2026-08-11 | Stable |
| 1.5.1 | 2026-07-10 | Stable |
| 1.5.0 | 2026-07-09 | Stable |
| 1.4.0 | 2026-07-06 | Stable |
| 1.3.1 | 2026-07-02 | Stable |
| 1.3.0 | 2026-07-01 | Stable |
| 1.2.3 | 2026-06-26 | Stable |
| 1.2.2 | 2026-06-25 | Stable |
| 1.2.1 | 2026-06-16 | Stable |
| 1.2.0 | 2026-06-16 | Stable |
| 1.1.0 | 2026-06-13 | Stable |
| 1.0.8 | 2026-05-14 | Stable |
| 1.0.7 | 2026-05-02 | Stable |
| 1.0.6 | 2026-05-01 | Stable |
| 1.0.5 | 2026-04-28 | Stable |
| 1.0.4 | 2026-04-22 | Stable |
| 1.0.3 | 2026-04-13 | Stable |
| 1.0.2 | 2026-04-10 | Stable |
| 1.0.1 | 2026-04-09 | Stable |
| 1.0.0 | 2026-04-09 | Initial Release |
