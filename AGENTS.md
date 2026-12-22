# Scriptlog Project - Agent Guidelines

## Test Account
- **Username**: `administrator` | **Password**: `4dMin(*)^`

---

# Project instructions

These rules apply to every automated or assistant-assisted change in this
repository. Follow them when verifying work and when synchronizing local and
GitHub branches.

## Test database isolation (mandatory)

- Automated tests **must** run against the disposable `blogware_test` database
  with an empty table prefix. Never point a test run at the runtime site
  database `blogwaredb`.
- `tests/test-environment.php` enforces this for every PHPUnit process and for
  the subprocesses it starts (API runners and the built-in PHP server). Do not
  remove, weaken, or bypass that file.
- `.env` and `config.php` describe the runtime site. Do **not** edit them to
  make tests pass, and never commit them (both are gitignored).
- If the test database is missing, create it once and seed it:
  `php tests/setup_test_db.php`
- Alternate disposable test databases may be selected only through the
  `TEST_DB_*` variables (for example `TEST_DB_NAME=blogware_ci`). The runtime
  name `blogwaredb` is rejected by the test bootstrap.
- Integration tests use real SQL against `blogware_test`; they must remain
  idempotent and must not assume data created by another test file.

## Verification before committing or pushing

Run these from the repository root and require a zero exit code:

```bash
# Default suite (unit, integration, service, smoke; API excluded)
php lib/vendor/bin/phpunit --configuration phpunit.xml \
  --testsuite "Scriptlog Test Suite" --no-coverage --colors=never

# API suite (starts subprocesses and a local PHP server)
php lib/vendor/bin/phpunit --configuration phpunit.xml \
  --testsuite "API Tests" --no-coverage --colors=never

# Static analysis required by CI
composer phpstan
```

- Fix failures in the tests or production code; do not silence them.
- Tests may regenerate tracked artifacts such as
  `codecity/codecity-data.json` and
  `public/files/cache/translations/en.json`. Revert those changes before
  committing unless the artifact change is intentional.
- Check `git status --short` before every commit and keep the working tree
  clean after pushing.

## Branch and remote synchronization

- `develop` is the integration branch; `main` is the release branch. Both must
  point at the same verified commit after synchronization.
- Use a Conventional Commit message for each logical change.
- Push `develop` first, then fast-forward `main` to the same commit and push it
  (`git checkout main && git merge --ff-only develop && git push origin main`).
  CI runs on pushes to `main`; a push only to `develop` does not exercise the
  full workflow.
- After pushing, verify that local and remote refs match for both branches:

```bash
git fetch origin --prune
git rev-parse main origin/main develop origin/develop
```

- Confirm the GitHub Actions runs for the pushed commit succeed:
  `gh run list --commit "$(git rev-parse HEAD)"`
- Report any workflow that is still running instead of assuming it passed.

## Code conventions

- Follow `README.md`, `CONTRIBUTING.md`, and
  `docs/dev-docs/DEVELOPER_GUIDE.md`.
- Keep production code and tests consistent with the surrounding style.
- Prefer fixing outdated test doubles/expectations when a constructor or
  constant change is intentional, rather than reverting intentional
  production behavior.

---

## Core Rules

1. **Keep working tree clean & commit after each task**: `git add -A && git commit -m "type(scope): description"` - never leave uncommitted changes. Use `git status` before considering work complete. Leave www-data owned files alone.
2. **Never delete existing files**: Ask the user before removing any file you didn't create.
3. **Read before editing**: Always read a file before modifying it.
4. **Plans go in `plan/`**: Always place implementation plans in the `plan/` directory.
5. **Respect existing code**: Propose changes before modifying. Don't rewrite working code. Don't change constants or logic flow without permission.
6. **No redundant files**: Before creating any new file, search the codebase (`grep`, `glob`) for existing implementations of the same logic, SQL, or configuration. Never duplicate what already exists.
7. **PHPDoc required**: Every class, interface, method, property, and constant must have complete PHPDoc at time of writing.
8. **Utility files**: All files in `lib/utility/` use **dash-lowercase** naming (e.g., `rate-limiter.php`).
9. **No database files in `lib/`**: `lib/` is for PHP classes only - no raw SQL files (`.sql`), migration scripts, or database dumps belong here. Migration SQL belongs in `install/` or as methods in DAO classes.
10. **Pre-commit hook enforces repo gates**: `.githooks/pre-commit` blocks commits that (a) add SQL files or non-class files to `lib/`, or (b) fail the PHP 7.4 compatibility sniff (`phpcs-compatibility.xml`, run on every staged PHP file). Run `git config core.hooksPath .githooks` after clone. Never bypass with `--no-verify`.
11. **Match the paradigm to the layer:**
    - **Object-oriented programming** for application architecture: controllers, services, DAOs/repositories, DTOs, interfaces, adapters, and plugins. Collaborators are constructor-injected, not fetched from globals.
    - **Functional programming** for business logic: validation, data transformation, content processing, and deterministic calculations. Classes are fine here - but the logic must be a pure function of its inputs: no hidden `$_POST`/`$_GET`/`$_SESSION`, clock (`date()`/`time()`), randomness, or database access inside. Read globals once at the boundary (controller or a `Dto::fromGlobals()` factory), pass values down as parameters, and return new values instead of mutating shared state.
    - **Procedural programming** for simple operations: small, single-purpose helper functions (e.g. in `lib/utility/`) with no hidden state.

    Functional programming here is not about writing PHP without classes. It is about making business logic predictable, composable, testable, and less dependent on mutable state - so business rules can be tested independently of infrastructure (no web server, database, or session required).
12. **Clean Code is about principles, not paradigms.** Clean Code generally means things like: 
    - Functions have one clear responsibility.
    - Names communicate intent.
    - Dependencies are explicit.
    - Side effects are controlled.
    - Business rules are separated from infrastructure.
    - Repetition is minimized.
    - Error handling is consistent.
    - Input is validated at boundaries.
    - Code is easy to test.
    - Modules have clear boundaries.
    - Complexity is kept under control.

---

## Documentation Map

Detailed references live in `docs/dev-docs/`. Link to these instead of duplicating content in this file.

| Topic | Document |
|-------|----------|
| Developer guide (architecture, DAO, service, controller, routing, i18n, security, Premium UI Standards §26) | `docs/dev-docs/DEVELOPER_GUIDE.md` |
| PHP runtime hardening (CVE-2026-109618 / CVE-2026-109619, patched versions, INI mitigations) | `docs/dev-docs/PHP_RUNTIME_HARDENING.md` |
| Testing (PHPUnit, PHPStan, coverage, CI) | `docs/dev-docs/TESTING_GUIDE.md` |
| Playwright test agents (planner → generator → healer, specs/, e2e/) | `docs/dev-docs/PLAYWRIGHT_AGENTS_GUIDE.md` |
| Theme development (escaping, templates, assets) | `docs/dev-docs/THEME_DEVELOPER_GUIDE.md` |
| HTMX theme development | `docs/dev-docs/HTMX_THEME_DEVELOPER_GUIDE.md` |
| Plugin development | `docs/dev-docs/PLUGIN_DEVELOPER_GUIDE.md` |
| REST API reference | `docs/dev-docs/API_DOCUMENTATION.md`, `docs/dev-docs/API_OPENAPI.yaml`, `docs/dev-docs/API_OPENAPI.json` |
| CLI usage and command reference | `docs/dev-docs/CLI_USAGE.md` |
| Database schema (26 base tables, columns, indexes) | `docs/dev-docs/DATABASE_SCHEMA_GUIDE.md` |
| i18n architecture | `docs/dev-docs/I18N_ARCHITECTURE.md` |
| i18n API | `docs/dev-docs/I18N_API.md` |
| i18n testing | `docs/dev-docs/I18N_TESTING_GUIDE.md` |
| Troubleshooting | `docs/dev-docs/TROUBLESHOOTING.md` |
| Deepshit guide (performance profiling with `deepshit.sh`) | `docs/dev-docs/DEEPSHIT_GUIDE.md` |
| Deepshit results table | `docs/dev-docs/DEEPSHIT_REPORT_TABLE.md` |
| Release process | `docs/dev-docs/RELEASE_GUIDE.md` |

---

## Architectural Layers

| Layer | Directory | Namespace | Files | Purpose |
|-------|-----------|-----------|-------|---------|
| Controller | `lib/controller/` | `Scriptlog\Controller` | 20 | HTTP handling, view rendering |
| API Controller | `lib/controller/api/` | `Scriptlog\Controller\Api` | 12 | RESTful API endpoints (incl. public info controller) |
| Service | `lib/service/` | `Scriptlog\Service` | 26 | Business logic, orchestration |
| DTO | `lib/dto/` | `Scriptlog\Dto` | 5 (2 + `api/` 3) | Data Transfer Objects (Controller ↔ Service) |
| DAO | `lib/dao/` | `Scriptlog\Dao` | 20 | Database CRUD (includes `ApiIdempotencyDao`) |
| Model | `lib/model/` | `Scriptlog\Model` | 9 | Frontend data retrieval |
| Handler | `lib/handler/` | `Scriptlog\Handler` | 13 (+ 35 admin commands) | Request dispatch (9 `FrontRequestHandler` implementations + admin command classes) |
| Core | `lib/core/` | `Scriptlog\Core` | 106 top-level (excludes `HTMLPurifier/` and `Theme/` subtrees) | Framework infrastructure |
| Validator | `lib/validator/` | `Scriptlog\Validator` | 5 | Input validation classes |
| Utility | `lib/utility/` | (none) | 233 | Helper functions, dash-lowercase files |
| Console | `lib/console/` | `Scriptlog\Console` | 106 | CLI kernel, commands, guards, adapters, services |

**Data flow**: Controller -> Service (↔ DTO) -> DAO -> Database
**CLI flow**: `bin/scriptlog` -> GuardFactory -> Command -> Console adapter -> Service -> DAO

---

## Architectural Consistency

The six-phase refactor is complete: centralized `ThemeRenderer`, `HandlerRegistry` with nine front handlers, centralized `DownloadController`, `FrontService` with the deprecated `FrontHelper` facade, frontend UI/UX work, and unit tests for the new abstractions.

See `plan/ARCHITECTURAL_CONSISTENCY_PLAN.md` for the phase-by-phase scope, status, verification trail, and risk register. Do not duplicate that plan here.

---

## PHP 7.4 Compatibility

- **No PHP 8.0+ features**: No attributes (`#[\Override]`), named arguments, match expressions, union types in signatures, constructor property promotion, readonly properties, enums, nullsafe `?->`, `str_contains`/`str_starts_with`/`str_ends_with`, or non-capturing catches.
- **Override convention**: Use PHPDoc `{@inheritDoc}` + `@see ParentClass::methodName()` - never `#[\Override]`.
- **Changed defaults**: Never rely on default parameter values for functions whose defaults changed in PHP 8.x (e.g. `html_entity_decode()` flags, `mb_strrpos()`/`array_key_exists()` messages, `json_encode()` of floats). Always pass flags explicitly.
- **Compatibility check**: `composer compat` runs PHP_CodeSniffer with the PHP 7.4 compatibility ruleset (`phpcs-compatibility.xml`). Run it on your files **before** committing. Enforced at commit time by the pre-commit hook (Rule 10).

---

## PHP 8.6 Compatibility (released 19 November 2026)

Official source: [PHP 8.6.0 release notes](https://www.php.net/releases/8.6/en.php) (section "Deprecations and Backward Compatibility Breaks"), [upgrade guide](https://www.php.net/manual/en/migration86.php), [ChangeLog](https://www.php.net/ChangeLog-8.php#PHP_8_6).

Scriptlog keeps its **source** PHP 7.4-compatible: `composer.json` still pins `config.platform.php` to `7.4.33` and requires `php >= 7.4`, and `composer compat` plus the pre-commit sniff remain the gate (Rule 10). PHP 8.6 is a **runtime** to evaluate, not permission to add 8.6-only syntax to `lib/`, `admin/`, `install/`, `api/` or themes. Runtime patch/CVE policy stays governed by `docs/dev-docs/PHP_RUNTIME_HARDENING.md` (`PhpRuntimeSecurityGuard` treats branches newer than 8.5 as patched at `8.5.12+`).

### Deprecations and backward compatibility breaks

- Using `return` inside a `finally` block is now deprecated, as it silently discards exceptions and overrides values returned from the `try` or `catch` block.
- Returning a value from `__construct()` or `__destruct()` is now deprecated, as is making them generators. Declaring a nullable return type for `__debugInfo()` is also deprecated.
- Using `let` or `is` as the name of a class, function, or constant is now deprecated. Using `_` as a constant name, `namespace` as a class constant name, or `readonly` as a function name is also deprecated.
- The mbstring regular expression functions such as `mb_ereg()` and `mb_split()` have been deprecated, as the underlying Oniguruma library is no longer maintained. PCRE functions with the `u` modifier can be used instead.
- The `is_double()`, `is_long()`, `is_integer()`, and `doubleval()` aliases have been deprecated. Use `is_float()`, `is_int()`, and `floatval()` instead.
- `spl_object_hash()` has been deprecated in favor of `spl_object_id()`, and `spl_classes()` in favor of `ReflectionExtension::getClassNames()`.
- Passing an object where an array is expected to `array_walk()`, `array_walk_recursive()`, `http_build_query()`, `mb_convert_variables()`, and compression functions and filters is now deprecated. Use `get_object_vars()` to convert the object first.
- `strcoll()` and the `SORT_LOCALE_STRING` sort flag have been deprecated. Use the `Collator` class from the intl extension instead.
- Passing a third argument to `define()` is now deprecated, as is calling `is_a()` or `is_subclass_of()` with a class name string when `$allow_string` is `false`.
- Using more than 16 filters in a `php://filter` URL without setting the `filter.max_filter_count` context option is now deprecated.
- Sessions are now more secure by default: `session.use_strict_mode` and `session.cookie_httponly` are enabled, and `session.cookie_samesite` is set to `Lax`.
- Custom session handlers that do not implement both `create_sid()` and `validateId()` are now deprecated.
- The `metaphone()`, `mysqli_get_charset()`, and `mysqli_stmt_init()` functions are now deprecated, along with the CSV methods of `SplFileObject` and the sorting, flag, and serialization methods of `ArrayIterator`.
- `trim()`, `ltrim()`, and `rtrim()` now also strip form feed (`\f`) characters by default.
- `fclose()`, `file_put_contents()`, and `copy()` now return `false` when flushing or closing the stream fails, instead of silently ignoring the failure.
- Many functions now throw a `ValueError` for out-of-range values, invalid flags, or strings containing NUL bytes, instead of silently truncating or ignoring them.

### Project impact (verified against this codebase, November 2026)

| PHP 8.6 change | First-party status | Action |
|---|---|---|
| `return` in `finally`; value/generator returned from `__construct()` / `__destruct()`; nullable `__debugInfo()` | No `return` in the only `finally` (`lib/utility/safe-zip-extract.php`); no nullable `__debugInfo()` | Do not introduce. Any code relying on `finally` overriding a return must be rewritten before upgrading. |
| Reserved names `let`, `is`, `_`, `namespace`, `readonly` | No such class/function/constant names in first-party code | Reject these names in new APIs, plugin/theme callbacks and constants. |
| mbstring regex (`mb_ereg()`, `mb_split()`, …) | No first-party use | Use PCRE with the `u` modifier; search already uses FULLTEXT via `SearchFinder`, not mbstring regex. |
| `is_double()`, `is_long()`, `is_integer()`, `doubleval()` | No first-party use | Use `is_float()`, `is_int()`, `floatval()`; grep vendor code on upgrade. |
| `spl_object_hash()`, `spl_classes()` | No first-party use | Use `spl_object_id()`, `ReflectionExtension::getClassNames()`. |
| Object passed where array expected (`array_walk*`, `http_build_query`, `mb_convert_variables`, compression functions/filters) | `http_build_query()` and `array_walk_recursive()` receive arrays (`Util.php`, `ApiHateoas.php`, utilities) | Keep passing arrays; call `get_object_vars()` first when a value might be an object. Check vendor code on upgrade. |
| `strcoll()`, `SORT_LOCALE_STRING` | No first-party use | Use `Collator` (intl) if locale-aware sorting is added later. |
| Third argument to `define()`; `is_a()` / `is_subclass_of()` class-name string with `$allow_string = false` | All first-party `define()` calls use two arguments; `is_a()` in `admin/authenticator.php` receives an object | Never add the third argument; keep `$allow_string` behaviour explicit. |
| `php://filter` with more than 16 filters and no `filter.max_filter_count` | `php://filter` appears only as a blocked token in `lib/utility/admin-tag-title.php` (plus a security test plan), never as an opened stream | Keep the upload blocklist; set the context option if a filter chain is ever needed. |
| Safer session defaults (`session.use_strict_mode`, `session.cookie_httponly`, `session.cookie_samesite=Lax`) | `SessionMaker` already sets `httponly` and `samesite=lax` explicitly; it does not set `use_strict_mode` | Do not disable strict mode. Explicit cookie params make 7.4 → 8.6 behaviour identical; re-test login and API session flows on 8.6. |
| Custom session handlers must implement `create_sid()` and `validateId()` | `SessionMaker extends \SessionHandler`, which implements both | Keep extending `\SessionHandler`, or implement both methods explicitly; never swap to a bare `SessionHandlerInterface` implementation. |
| `metaphone()`, `mysqli_get_charset()`, `mysqli_stmt_init()`, `SplFileObject` CSV methods, `ArrayIterator` sorting/flag/serialization methods | Only `SplFileObject` (`lib/utility/archive-scanner.php`, via `scanFile()`) and `ArrayIterator` (one unit test) appear; no deprecated methods called | No change needed; avoid these methods in new code and check vendor code on upgrade. |
| `trim()` / `ltrim()` / `rtrim()` strip `\f` | Used widely for input cleanup | Do not rely on `\f` surviving a trim; strip characters explicitly when exact bytes matter. |
| `fclose()`, `file_put_contents()`, `copy()` return `false` on flush/close failure | Many call sites (`page-cache.php`, `RateLimiter.php`, `TranslationLoader.php`, `ScriptlogCryptonize.php`, install/setup helpers); some already check `!== false` | Check return values for durable writes (config, keys, cache, logs); a write is not complete until it succeeds. |
| `ValueError` for out-of-range values, invalid flags or NUL bytes | New risk at validation boundaries | Reject NUL bytes in DTO/Validator input before string/filesystem calls; catch `\ValueError` where bad values can reach internals. |

Before moving production traffic to an 8.6 worker, re-run `composer compat`, `php -d error_reporting='E_ALL' lib/vendor/bin/phpunit --no-coverage` and `php bin/php-security-check.php` on that runtime. These are deprecations, not immediate removals, but they must not be used in new code.

---

## Engineering Standards (Senior PHP Developer)

Production-grade standards for all new and modified code. When a generic guideline below conflicts with the enforced project standard (**PHP 7.4+, DAO layer, plain PDO**), **the project standard wins**.

### Code quality (reconciled with PHP 7.4)

- Typed properties (PHP 7.4) and explicit return types: use them.
- `declare(strict_types=1);`: preferred for **new** files; never add it retroactively to existing files without re-running their tests.
- **PHP 8.0/8.1 features are rejected by the pre-commit gate** - never use them (see PHP 7.4 Compatibility for the full list).
- Never rely on default parameter values changed in PHP 8.x - pass flags explicitly (see PHP 7.4 Compatibility).
- Complete PHPDoc on every class/method/property/constant (Rule 7).

### Architecture

- **Controller -> Service (↔ DTO) -> DAO**. No SQL in controllers, no business logic in views.
- **Constructor injection** for services/DAOs - no `new` buried inside business logic classes; inject or use a factory/container.
- Prefer DTOs/typed value objects over raw arrays across the Controller↔Service boundary.
- No god classes - single responsibility.
- Input handling: prefer a Request/Input abstraction for **new** endpoints. Existing controllers read superglobals (`$_GET`, `$_POST`, `$_SERVER`) directly - do not refactor them wholesale without approval (Rule 5).

### Error handling

- Typed domain exceptions (`PostNotFoundException`, `ValidationException`, `UnauthorizedActionException`) raised in services, caught at the controller boundary and mapped to proper HTTP responses.
- Never expose stack traces or raw DB errors to the client.
- Centralize validation in Validator/DTO classes - not scattered inline `if` checks in controllers.

### Database - data integrity & performance

- PDO prepared statements with bound parameters, always. Never string-concatenate user input into SQL.
- Name columns explicitly - no `SELECT *` in production code.
- Avoid N+1 queries - batch-fetch related data (authors, tags, comment counts) via joins or `WHERE IN`.
- Consider indexes for every new query condition (slug, status, published_at, category_id, foreign keys).
- Pagination: keyset/cursor for large tables; plain `OFFSET` only for small sets.
- Consider caching for expensive/repeated reads.
- Slugs unique and sanitized before persistence. Deletes soft (status flag) or properly cascaded. Draft/published/scheduled transitions explicit and validated. Timestamps stored in UTC; convert to local time only at the display layer.

### Security checklist (apply proactively to any feature)

- All queries parameterized - no raw interpolation.
- Post/comment/user-generated content sanitized on input or escaped on output (XSS).
- CSRF token on every state-changing form (create/edit/delete/publish).
- File uploads validated by real MIME type (not extension/header), size-limited, stored with randomized non-executable filenames, images re-encoded.
- Passwords via `password_hash()`/`password_verify()`, login rate-limited, session ID regenerated on privilege change.
- Authorization enforced server-side per role (admin/editor/author/reader) - never inferred from hidden UI.
- Comment/contact/register forms: honeypot field and/or per-IP session throttling.

See the **Security Patterns** table below for the current implementations.

### SEO & operational

- Canonical URLs on tag/category/archive views. Sitemap and meta tags updated when content changes.
- Schema changes shipped as versioned migrations in `install/` - never manual production edits.
- Emails through a proper mailer/queue, not bare `mail()`.

### Testing

- Every new Service ships a PHPUnit test covering: happy path, at least one validation failure, one authorization failure. New Validators/DTOs likewise.
- **Static analysis is a hard gate**: both `composer phpstan` and `composer psalm` must pass with **zero errors** before any commit or handoff. Do not leave new findings, and do not hide them by widening `psalm-baseline.xml` or adding suppressions; any unavoidable baseline change must be justified in the commit message.
- Other pre-commit checks: `php -l` on changed PHP files and `composer compat` (PHP 7.4 compatibility). See `## Testing` below for commands and CI scope.

---

## Development Workflow

1. **Understand**: Read relevant docs and existing code
2. **Plan**: Identify files to create/modify
3. **Search first (Rule 6)**: Before creating any file, `grep`/`glob` for existing implementations - no duplicates
4. **Implement**: DAO -> Service -> Controller -> Routes -> Templates
5. **Test**: `lib/vendor/bin/phpunit` + `php -l file.php` + `composer compat` + `composer phpstan` + `composer psalm` on changed PHP files (both static analyzers must report zero errors)
6. **Commit**: per Rule 1 - `git add -A && git commit -m "type(scope): description"`
7. **Deliverables**: Ship complete, runnable class files (not fragments); state assumptions; after any feature, list which security/quality checklist items applied (and any deliberately skipped out of scope); include the PHPUnit test for new Services/Validators.

### Commit Convention (Conventional Commits 1.0.0)

```
type(scope): description
```

| Type | Usage | SemVer |
|------|-------|--------|
| `feat` | New feature | MINOR |
| `fix` | Bug fix | PATCH |
| `docs` | Documentation | - |
| `refactor` | Code change (no bug/feature) | - |
| `perf` | Performance improvement | - |
| `test` | Tests | - |
| `chore` | Maintenance | - |

Breaking changes: `feat(api)!: ...` or `BREAKING CHANGE:` footer.

---

## Key Files Reference

| File | Purpose |
|------|---------|
| `lib/main.php` | Application bootstrap |
| `lib/core/Bootstrap.php` | Initialization, service container, routes |
| `lib/core/Dispatcher.php` | URL routing, 404 validation |
| `lib/core/HandleRequest.php` | Frontend request dispatching |
| `lib/core/Authentication.php` | User auth, cookie management |
| `lib/core/DbFactory.php` | PDO database connection |
| `lib/core/Db.php` | Database wrapper with prefix handling |
| `lib/common.php` | Constants (APP_ROOT, APP_IMAGE, etc.) |
| `lib/autoload-aliases.php` | 234 class_alias() entries |
| `lib/autoload-aliases-map.php` | Lazy autoloader alias map (234 entries) |
| `lib/core/I18nManager.php` | Frontend i18n manager |
| `config.php` | App configuration (gitignored) |
| `lib/core/SearchFinder.php` | Search engine - FULLTEXT `MATCH ... AGAINST` queries on tbl_posts |
| `lib/controller/SearchController.php` | Frontend search page (`/search`) |
| `lib/controller/api/SearchApiController.php` | REST API search endpoint |
| `bin/scriptlog` | CLI entry point and command registration (see `docs/dev-docs/CLI_USAGE.md`) |
| `lib/console/` | CLI kernel, commands, guards, adapters, and services |

---

## Database

MySQL/MariaDB with **26 base tables** (see `docs/dev-docs/DATABASE_SCHEMA_GUIDE.md` for the full column-level reference). Fresh installs create the full schema from `install/include/dbtable.php` and default settings/seed data from `install/include/setup.php`; users should not need to run migration scripts after a new installation. The CLI-only `install/migrate-*.php` scripts exist for upgrading existing installations created before a schema or setting change was added to the installer. Production tables use a table prefix generated randomly during installation and stored under `db.prefix` in the created config (the `tpglkl_` value in the stock `config.php` is only a fallback placeholder); the test DB (`blogware_test`) uses unprefixed names.

| Table | Purpose |
|-------|---------|
| `tbl_users` | User accounts: login, email, bcrypt password, role (`user_level`), ban/lockout, sign-in count |
| `tbl_user_token` | Persistent auth tokens (selector_hash + pwd_hash, expiry) |
| `tbl_login_attempt` | Failed-login tracking by IP for rate limiting/lockout |
| `tbl_posts` | Posts & pages: content, slug, status, visibility, password, tags, type, locale |
| `tbl_media` | Media library items |
| `tbl_mediameta` | Per-media key-value metadata |
| `tbl_media_download` | Secure download grants (UUID identifier, expiry, IP) |
| `tbl_download_log` | Audit log of media downloads |
| `tbl_topics` | Categories |
| `tbl_post_topic` | Many-to-many post ↔ category |
| `tbl_comments` | Comments with nested replies (`comment_parent_id`) |
| `tbl_menu` | Navigation menu items (label, link, parent, sort, locale) |
| `tbl_plugin` | Registered plugins |
| `tbl_settings` | Configuration key-value store |
| `tbl_themes` | Registered themes |
| `tbl_theme_licenses` | Premium theme license activations |
| `tbl_consents` | GDPR cookie/consent records (type, accepted/rejected, IP) |
| `tbl_data_requests` | GDPR data access/erasure requests (status lifecycle) |
| `tbl_privacy_logs` | Audit log of privacy actions |
| `tbl_privacy_policies` | Localized privacy policy content |
| `tbl_languages` | Supported languages (en, ar, zh, fr, ru, es, id) |
| `tbl_translations` | UI translations by language |
| `tbl_api_keys` | API keys (bcrypt hash, FK -> `tbl_users`, expiry, revoked, last_used) |
| `tbl_api_idempotency` | API `Idempotency-Key` replay state (request fingerprint + recorded outcome) |
| `tbl_cli_audit_log` | CLI command audit trail for commands that use `ServiceFactory::auditLog()` (command, redacted arguments, OS user, cwd, exit code, timestamp) |
| `tbl_migrations` | Applied schema migration tracking (migration name, batch, execution time) |

Note: 20 DAO classes cover the core tables, including `ApiIdempotencyDao` for `tbl_api_idempotency`. `tbl_login_attempt`, `tbl_api_keys`, `tbl_mediameta`, `tbl_media_download`, `tbl_download_log`, `tbl_cli_audit_log`, and `tbl_migrations` have no dedicated DAO. `tbl_cli_audit_log` and `tbl_migrations` are accessed through the CLI adapters and services (`DatabaseAuditLog`, `SchemaMigrationService`); the others are accessed via core/services/utilities. The four commands wired directly to `NullAuditLog` (`about`, `doctor`, `cache:clear`, `install`) do not write `tbl_cli_audit_log`.

---

## Routing

Routes defined in `lib/core/Bootstrap.php`:

```
/                              -> home
/category/{category}           -> category archive
/archive/{month}/{year}        -> monthly archive
/archives                      -> archive index
/blog                          -> blog listing
/page/{page}                   -> static page
/post/{id}/{slug}              -> single post
/tag/{tag}                     -> tag archive
/privacy                       -> privacy policy
/locale                        -> locale/language switching
/search                        -> search results
/download/{identifier}         -> download page
/download/{identifier}/file    -> download file
```

**404 handling**: Done in Dispatcher's `validateContentExists()`, NEVER in templates. Content is validated via `FrontService` (through the `front_service()` helper); `FrontHelper` is deprecated and only kept for backward compatibility.

**Canonical URLs**: Dispatcher validates slug matches database - mismatches return 404.

**Search**: See `docs/dev-docs/DEVELOPER_GUIDE.md` §25 (Search Functionality) for full architecture - `SearchController`, `SearchApiController`, `SearchFinder`, `search.php` template, AJAX flow, and i18n keys.

---

## Theme Development

See `docs/dev-docs/THEME_DEVELOPER_GUIDE.md` for the full guide and `docs/dev-docs/HTMX_THEME_DEVELOPER_GUIDE.md` for the HTMX theme.

- Templates in `public/themes/{name}/`
- **Never** call `call_theme_header()` or `call_theme_footer()` in templates - `ThemeRenderer` (or `HandleRequest.php` for query-string mode) loads them automatically: header -> content -> footer
- Each route maps directly to `{routeKey}.php`; there is **no** `index.php` fallback
- **Single escaping boundary**: use `theme_escape_html()` (defined in `lib/utility/theme-escape.php`) for all dynamic output (see `THEME_DEVELOPER_GUIDE.md` §12.2); do NOT chain `htmlout()` with `safe_html()`
- Theme metadata in `theme.ini`
- Key templates: `home.php`, `single.php`, `page.php`, `category.php`, `tag.php`, `archive.php`, `archives.php`, `privacy.php`, `404.php`, `download.php`, `search.php`
- Assets: `assets/css/`, `assets/js/`, `assets/vendor/`
- Minification: `tmp/minify.php` generates `.min.css`/`.min.js` from source files (pass a theme name to scope it: `php tmp/minify.php blog`) and resyncs the `sha384` SRI hashes in that theme's templates
- Themes: `blog`, `tastybites`, `restoblog`, `valdur` (see `plan/THEME_IMPLEMENTATION_PLAN.md`)

---

## i18n System

| Aspect | Admin Panel | Frontend |
|--------|-------------|----------|
| Mechanism | Hybrid: DB + hardcoded fallback | `I18nManager` + JSON files in `public/themes/{theme}/lang/` |
| Function | `admin_translate('key')`, `admin_t('key')` | `t('key')` |
| Locale | `admin_get_locale()`, `admin_set_locale(locale)` | `get_locale()`, `detect_browser_locale()` |
| RTL | `admin_is_rtl()` | `is_rtl()` |
| Switching | admin panel | `/locale` route + `?switch-lang={code}` (handled in `lib/main.php`) |

**Translation keys**: Use dot notation (`nav.dashboard`, `form.save`), not camelCase.
**Content i18n**: Posts, topics, and menus have `*_locale` columns.
**Reference**: `docs/dev-docs/I18N_ARCHITECTURE.md`, `docs/dev-docs/I18N_API.md`, `docs/dev-docs/I18N_TESTING_GUIDE.md`.

---

## API (RESTful)

Base URL: `/api/v1/` - see `docs/dev-docs/API_DOCUMENTATION.md` and `docs/dev-docs/API_OPENAPI.yaml`.

Features:
- Rate limiting: 60 read / 20 write requests per minute by default (configurable via the `api_rate_limit_*` settings)
- HATEOAS links on all responses
- ETag/Last-Modified caching
- Authentication: API key, Bearer token, or session cookie
- PATCH support for partial updates
- Optional `Idempotency-Key` replay protection for create/delete operations (`tbl_api_idempotency`)
- 12 API controllers; the root `GET /api/v1` info endpoint is served by `lib/controller/api/ApiController.php`

---

## Security Patterns

| Concern | Implementation |
|---------|---------------|
| SQL injection | PDO prepared statements everywhere |
| XSS | `Sanitize` class + HTMLPurifier; output escaped with `theme_escape_html()` in themes |
| CSRF | `CSRFGuard` class + token validation |
| Auth cookies | Defuse/php-encryption |
| Sessions | `SessionMaker` with IP+UserAgent fingerprinting |
| Passwords | `password_hash()` (bcrypt) |
| File access | Direct-access guards (`defined('SCRIPTLOG') \|\| die(...)`) on library/theme files; front, admin, and API entry points bootstrap with `lib/main.php` or define `SCRIPTLOG` themselves |
| Sensitive files | `.htaccess` blocks sensitive extensions, `config.php`, `lib/`, and web access to `install/migrate-*.php`; the generated `nginx-rewrites.conf` provides equivalent nginx rules |

**Output escaping boundary**: The single theme escaping boundary is `theme_escape_html()` (see `docs/dev-docs/THEME_DEVELOPER_GUIDE.md` §12.2). Avoid the legacy `htmlout()` pitfall: `htmlout()` chains `safe_html()` + `escape_html()` (Laminas) - the latter lacks `double_encode=false`, so it re-encodes valid entities like `&quot;` into `&amp;quot;`. Use `safe_html()` only on content pre-sanitized by `paragraph_trim()`, never chain both.

---

## Testing

```bash
lib/vendor/bin/phpunit                                    # All tests
lib/vendor/bin/phpunit --testsuite "Unit Tests"           # CI suite
lib/vendor/bin/phpunit tests/unit/FrontServiceTest.php    # Specific test
composer phpstan                                          # Must pass with zero errors
composer psalm                                            # Must pass with zero errors
```

Last full run (21 December 2026, PHP 8.5.13, `php -d error_reporting='E_ALL' lib/vendor/bin/phpunit --no-coverage`): **3,615 tests, 17,787 assertions** (37 skipped, 59 risky, 0 failures/errors). Smoke tests skip cleanly when `TEST_BASE_URL` is unreachable. The `Unit Tests` suite passes (2,306 tests, 14,679 assertions, 16 skipped) and the `API Tests` suite passes (212 tests, 1,616 assertions). PHPUnit 9.6.38. Test totals move quickly - rerun the suite to refresh them. See `docs/dev-docs/TESTING_GUIDE.md` for metrics, coverage plan, and PHPStan setup.

> PHPUnit binary lives at `lib/vendor/bin/phpunit` (there is no `vendor/bin/phpunit`).
> Run with full error reporting as in local development:
> `php -d error_reporting='E_ALL' lib/vendor/bin/phpunit ...`

**Quality gates**: `composer compat` (PHP 7.4 compatibility, enforced by the pre-commit hook), `composer phpstan` (must report zero errors; `composer.json` runs `phpstan analyse lib --level 1`, while `phpstan.neon` pins `phpVersion: 70400` and `level: 0` - a bare `phpstan analyse` therefore runs at level 0 and CI uses level 1), `composer psalm` (must report zero errors; runs with `--php-version=7.4` and `psalm-baseline.xml`), plus `composer phpcs`, `composer phpmd`, `composer rector`, and `composer csfix` - see `composer.json` for all scripts. CI (`.github/workflows/tests.yml`, PHP 8.1) runs the `Unit Tests` suite and `composer phpstan` on pushes and pull requests to `main`, plus a `console-cross-platform` job that runs `tests/unit/Console` and `php bin/scriptlog about --json` on Ubuntu, macOS, and Windows; CI does **not** yet run Psalm, so run it locally before committing. Coverage needs Xdebug; run `composer test:coverage` rather than relying on a stored percentage.

---

## Troubleshooting

See `docs/dev-docs/TROUBLESHOOTING.md` for documented issues and solutions covering:
- Installation, database, post/content, image/media, auth/session,
  i18n/translation, API, navigation/URL, theme, and server/config issues.