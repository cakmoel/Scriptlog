# Testing Guide - Scriptlog

**Version:** 1.17.0 | **Last Updated:** December 2026

---

## Table of Contents

1. [Overview](#1-overview)
2. [PHPUnit Testing](#2-phpunit-testing)
3. [Test Coverage Plan](#3-test-coverage-plan)
4. [Static Analysis with PHPStan](#4-static-analysis-with-phpstan)
5. [Running Tests](#5-running-tests)
6. [Test Database Setup](#6-test-database-setup)
7. [Writing Tests](#7-writing-tests)
8. [CI/CD Integration](#8-cicd-integration)

---

## 1. Overview

This project uses two complementary testing approaches:

| Tool | Purpose | Coverage |
|------|---------|----------|
| **PHPUnit** | Unit and integration testing | Functional correctness |
| **PHPStan** | Static code analysis | Type safety, code quality |

---

## 2. PHPUnit Testing

### Test Suite Metrics

| Metric | Value |
|--------|-------|
| **Total Tests** | 3,462 (3,250 default suite + 212 API suite) |
| **Test Files** | 285 |
| **Assertions** | 16,534 (14,918 default suite + 1,616 API suite) |
| **Failures / Skipped / Risky** | 0 failures, 0 errors, 37 skipped (environment-gated), 59 risky |
| **PHPUnit Version** | 9.6.39 |
| **Target Coverage** | 40% reached; 90% plan in progress |
| **Current Coverage** | **46.98% lines overall** (14,985/31,897), **48.52% first-party** (14,596/30,085), 42.73% methods (1,128/2,640) |

> Measured 2026-12-22 with subprocess and bootstrap coverage merged (see the coverage pipeline below); the 2026-12-10 run measured 44.04% overall and 45.60% first-party. The parent-only measurement, which cannot see subprocess tests, was 35.62% (10,153/28,507). Rerun the suite to refresh these totals.

### Test Categories

| Category | Description |
|----------|-------------|
| **Unit Tests** | Utility function tests, class existence tests |
| **Integration Tests** | Database CRUD operations using `blogware_test` database |
| **Service Tests** | Business-logic tests for `lib/service/` classes |
| **API Tests** | REST API tests under `tests/api/`, run via the dedicated API Tests suite |

---

## 3. Test Coverage Plan

The phases below were the plan used to grow the suite, and all of them are
complete. The 40% line goal is met under the corrected measurement
(44.04% overall on 2026-12-10). The follow-up 90% plan is in progress:
`plan/COVERAGE_90_PERCENT_PLAN.md` (Stage 0 re-verified 2026-12-22,
re-baselined at 48.52% first-party, 14,596/30,085). The original 40% plan
remains at `plan/COVERAGE_40_PERCENT_PLAN.md`.

### Current State

| Category | Files |
|----------|-------|
| Core classes (`lib/core`, excl. HTMLPurifier) | 104 |
| DAO classes | 20 |
| Service classes | 26 |
| Controller classes (incl. 12 API) | 32 |
| Handler classes (incl. admin commands) | 48 |
| Model classes | 9 |
| Validator classes | 5 |
| DTO classes (incl. `dto/api/`) | 5 |
| Utility function files | 231 |

### Coverage Measurement Pipeline (December 2026)

The parent PHPUnit process cannot see code executed in subprocesses (API controller tests run in child processes) or in bootstrap files loaded before coverage starts. The measured pipeline merges both:

| Component | Path | Purpose |
|-----------|------|---------|
| Child coverage in API runner | `tests/api/runner.php` | Records raw Xdebug lines when `SCRIPTLOG_CHILD_COVERAGE_DIR` is set |
| Bootstrap request runner | `tests/coverage/request-runner.php` | Executes one real `index.php` request so bootstrap files are measured |
| Merge tool | `bin/coverage-merge.php` | Appends child data to the parent `--coverage-php` report and writes Clover |
| Budget gate | `bin/coverage-budget.php` | Fails when first-party lines are below the threshold |

Measured on 2026-12-22: **46.98% overall** and **48.52% first-party**, against the parent-only 35.62% (measured 2026-12-10). Child data is collected with `XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE` so unexecuted lines stay in the denominator. Replication commands are in section 5 and in `plan/COVERAGE_BASELINE_2026-12-22.md` (the 2026-12-10 record is `plan/COVERAGE_BASELINE_2026-12-10.md`).

### Test-Scenario Plan to Reach 40%

#### Phase 1: Expand Integration Tests (HIGH)
Add deep coverage for all DAO methods.

| Area | Tests |
|------|-------|
| UserDao | 15 |
| PostDao | 15 |
| TopicDao | 10 |
| CommentDao | 10 |
| MediaDao | 10 |
| PageDao | 8 |
| MenuDao | 6 |
| PluginDao | 6 |
| ThemeDao | 6 |
| ConfigurationDao | 6 |
| **Phase 1 Total** | **92** |

#### Phase 2: Service Layer Tests (HIGH)
Test business logic in Service classes.

| Area | Tests |
|------|-------|
| UserService | 15 |
| PostService | 12 |
| TopicService | 8 |
| CommentService | 10 |
| MediaService | 8 |
| ConfigurationService | 6 |
| ThemeService | 6 |
| PluginService | 6 |
| DownloadService | 4 |
| NotificationService | 13 |
| **Phase 2 Total** | **88** |

#### Phase 3: Core Class Tests (MEDIUM)
Test critical core functionality.

| Area | Tests |
|------|-------|
| Authentication | 10 |
| SessionMaker | 8 |
| FormValidator | 15 |
| Paginator | 8 |
| Sanitize | 8 |
| DbFactory | 4 |
| Dispatcher | 6 |
| View | 6 |
| **Phase 3 Total** | **65** |

#### Phase 4: Controller Tests (MEDIUM)
Test HTTP request handling.

| Area | Tests |
|------|-------|
| PostController | 8 |
| UserController | 8 |
| CommentController | 6 |
| MediaController | 6 |
| TopicController | 6 |
| **Phase 4 Total** | **34** |

#### Phase 5: Additional Utility Coverage (LOW)
Fill gaps in utility function testing.

| Area | Tests |
|------|-------|
| Upload utilities | 8 |
| Security utilities | 6 |
| Email utilities | 4 |
| Session utilities | 4 |
| Cache utilities | 4 |
| **Phase 5 Total** | **26** |

### Implementation Summary

| Phase | Priority | Status | New Tests | Cumulative Total |
|-------|----------|--------|-----------|----------|
| Pre-existing | - | ✅ Complete | 833 | 833 |
| Phase 1: DAO Integration | HIGH | ✅ Complete | 92 | 925 |
| Phase 2: Service Layer | HIGH | ✅ Complete | 148 | 1,073 |
| Phase 3: Core Classes | MEDIUM | ✅ Complete | 65 | 1,138 |
| Phase 4: Controllers | MEDIUM | ✅ Complete | 34 | 1,172 |
| Phase 5: Utilities | LOW | ✅ Complete | 68 | 1,240 |
| Password Protected Posts | HIGH | ✅ Complete | 42 | separate batch |

**New tests added in phases 1-5**: 407
**Cumulative total after phases 1-5**: 1,240
**Total Suite at plan time**: 2,664 tests across 203 files, 8,890 assertions
**Total Suite now (2026-12-12)**: 3,462 tests across 285 files, 16,534 assertions

> The table records the original coverage plan and its completion status. The password-protected batch (42 tests) was recorded separately, so its row does not continue the cumulative column. The current totals come from the measured run described in section 2; these numbers move with every commit, so rerun the suite to refresh them.

### Recently Added Tests

#### Coverage Sprint (December 2026)
31 new test files added while executing the coverage plans (all pass in isolation):

| Area | Files |
|------|-------|
| Services | `tests/service/{ReplyService,LanguageService,TranslationService,ExportService,MigrationService}Test.php`, `tests/unit/CacheVersionServiceTest.php` |
| Core | `tests/unit/{DateGenerator,ResponsiveCaptcha,Html,SitemapService,SyntaxHighlight,DbMySQLi,AuthenticationAccess}Test.php` |
| Controllers | `tests/unit/{Reply,Menu,Theme,Configuration,Page,Plugin,Media,User,Locale,Export,Import,Language,Translation,Post}ControllerTest.php` |
| Handlers | `tests/unit/handlers/FrontHandlersTest.php` |
| Models | `tests/unit/DownloadModelTest.php` |
| DAO | `tests/unit/ApiIdempotencyDaoTest.php` |
| Coverage gate | `tests/unit/CoverageBudgetTest.php` |

#### Medoo and Membership Utilities Tests (April 2026)
- ✓ `tests/unit/MedooinFunctionsTest.php` (26 tests)
  - Tests for `is_medoo_database()`, `is_db_database()`, `db_build_where()`
  - Tests for `medoo_select()`, `medoo_insert()`, `medoo_update()`, `medoo_delete()`
  - Tests for PDO::FETCH_ASSOC return format compatibility

- ✓ `tests/integration/MedooinIntegrationTest.php` (8+ tests)
  - Integration tests for database selection and operations
  - Tests for table prefix handling

- ✓ `tests/unit/MembershipFunctionsTest.php` (26 tests)
  - Tests for `is_registration_unable()`, `membership_default_role()`
  - Tests for `membership_get_role()`, `membership_get_role_name()`
  - Tests for registration role and user level mappings

- ✓ `tests/integration/MembershipIntegrationTest.php` (8 tests)
  - Integration tests for membership settings and role configuration

#### API Entry Point Tests (November 2026, no longer present)
- The former `tests/api/unit/ApiEntryPointTest.php` (44 tests) is not in the
  current tree. Current API coverage lives in `tests/api/unit/` and
  `tests/smoke/`.
  - Route-table wiring for every GET, write and search sub-route in `api/index.php`
  - QUERY routes verified through the OPTIONS `Allow` header (PHP's built-in
    server rejects unknown methods with 501 before the entry point runs)
  - Service descriptor + HATEOAS discovery links on `GET /api/v1`
  - Security headers, `X-API-Version`, JSON `Content-Type`
  - Accept negotiation (406 + `Accept: application/json` hint) and supported variants
  - CSRF-token helper, OpenAPI endpoint, 404 envelope for unknown paths
  - CORS: configured origin reflected, unlisted origin never echoed
  - Pins `api/index.php` to `require` (no `require_once`) for hard dependencies,
    with the OpenAPI helper behind a `function_exists()` guard

#### OpenAPI Route Coverage Tests (November 2026, no longer present)
- The former `tests/unit/OpenApiSpecRouteCoverageTest.php` (6 tests, 130
  assertions) is not in the current tree; OpenAPI verification continues in
  `tests/unit/OpenApiSpecVerificationTest.php` and
  `tests/unit/GenerateOpenApiSpecTest.php`.
  - Contract test between the route table in `api/index.php` and `openapi.json`
    (the file `GET /api/v1/openapi.json` serves verbatim)
  - Both directions: every registered path is documented, every documented
    path is registered
  - HTTP-method parity per path, so a `PUT`/`PATCH`/`DELETE` added on one side
    only is caught (path-name-only comparison misses it)
  - `QUERY` routes documented under the `x-query` extension, never as `GET`
  - Every `{parameter}` in a documented path is declared by each operation,
    with `$ref` resolved into `components/parameters`, `in: path`, and
    `required: true` enforced
  - Normalises `posts/(?P<id>[0-9]+)` to `/posts/{id}` and fails if raw regex
    survives the translation, so a parser regression cannot pass vacuously
  - Static file comparison only - no database, no HTTP server

#### PostDao Security Tests (April 2026)
- ✓ `tests/unit/PostDaoSecurityTest.php` (6 tests)
  - Verifies onlyPublished parameter defaults to true in findPosts()
  - Verifies onlyPublished parameter defaults to true in findPost()
  - Verifies author parameter is properly defined
  - Verifies ORDER BY column whitelist prevents SQL injection
  - Verifies status filter: post_status = 'publish'
  - Verifies visibility filter: post_visibility = 'public'

### Test files created for the 40% coverage goal

All planned test files are in place.

#### Phase 1 - DAO Integration Tests (Complete)
- ✓ `tests/integration/UserDaoIntegrationTest.php`
- ✓ `tests/integration/PostDaoIntegrationTest.php` (Includes performance/eager loading tests)
- ✓ `tests/integration/PostDaoMethodIntegrationTest.php`
- ✓ `tests/integration/TopicDaoTest.php`
- ✓ `tests/integration/PageDaoIntegrationTest.php`
- ✓ `tests/integration/MenuDaoIntegrationTest.php`
- ✓ `tests/integration/PluginDaoIntegrationTest.php`
- ✓ `tests/integration/ThemeDaoIntegrationTest.php`

#### Password-Protected Posts Tests (April 2026)

**Total: 42 tests across 3 files**

- ✓ `tests/unit/ProtectedPostTest.php` (11 tests)
  - Tests for `protect_post()`, `encrypt_post()`, `decrypt_post()`
  - Tests for `checking_post_password()`, `grab_post_protected()`
  - Visibility validation tests (public, private, protected)

- ✓ `tests/unit/ProtectedPostRateLimitTest.php` (20 tests)
  - Rate limiting logic tests (5 attempts limit per 15 minutes)
  - Old attempts expiration tests
  - Separate limits per post ID and IP
  - Password strength validation tests (length, uppercase, lowercase, number, special char)
  - Session-based unlock storage tests
  - Tests for: `is_unlock_rate_limited()`, `track_failed_unlock_attempt()`, `clear_failed_unlock_attempts()`, `get_failed_unlock_attempts()`, `check_post_password_strength()`

- ✓ `tests/unit/PostControllerProtectedPostTest.php` (11 tests)
  - Visibility validation tests (public, private, protected)
  - Password validation for protected posts
  - Content encryption/decryption flow
  - Session handling for protected posts
  - Form validation error handling
  - CSRF protection tests
  - Required field validation tests

#### Phase 2 - Service Layer Tests (Complete)
- ✓ `tests/service/UserServiceTest.php` (18 tests)
- ✓ `tests/service/PostServiceTest.php` (24 tests)
- ✓ `tests/service/TopicServiceTest.php` (7 tests)
- ✓ `tests/service/CommentServiceTest.php` (10 tests)
- ✓ `tests/service/MediaServiceTest.php` (16 tests)
- ✓ `tests/service/ConfigurationServiceTest.php` (10 tests)
- ✓ `tests/service/ThemeServiceTest.php` (10 tests)
- ✓ `tests/service/PluginServiceTest.php` (13 tests)
- ✓ `tests/service/MenuServiceTest.php` (14 tests)
- ✓ `tests/service/PageServiceTest.php` (16 tests)
- ✓ `tests/service/NotificationServiceTest.php` (14 tests)
- ✓ `tests/service/DataRequestServiceTest.php`
- ✓ `tests/service/ScheduledPostServiceTest.php`
- ✓ `tests/service/DownloadCreateLinkTest.php`

#### Phase 3 - Core Class Tests (Complete) - 65 tests
Core tests live in `tests/core/` and `tests/unit/`. The dedicated `SessionMaker`, `Paginator`, `Sanitize`, `DbFactory`, and `View` test files were later removed during test consolidation; those classes are still exercised indirectly by integration and service tests.
- ✓ `tests/core/AuthenticationTest.php` (10 tests - user access control, cookie handling, login)
- ✓ `tests/core/FormValidatorTest.php` (15 tests - input validation, sanitization, JSON output)
- ✓ `tests/unit/DispatcherDispatchTest.php` (6 tests - URL routing, content validation, 404 handling)

#### Phase 4 - Controller Tests (Complete)

The original `tests/controller/*` files were consolidated into `tests/unit/` and `tests/api/unit/`. Current controller test files:

- ✓ `tests/unit/PostControllerProtectedPostTest.php` (11 tests)
- ✓ `tests/unit/PostControllerValidationTest.php`
- ✓ `tests/unit/SearchControllerTest.php`
- ✓ `tests/unit/ApiControllerTest.php`
- ✓ `tests/unit/QueryApiControllerTest.php`
- ✓ `tests/unit/SearchApiControllerTest.php`
- ✓ `tests/api/unit/*ApiControllerTest.php` (10 API endpoint controller tests)

#### Unit Tests (112 files; the main ones are listed below)
- ✓ `tests/unit/AdminLocaleInitializationTest.php`
- ✓ `tests/unit/ApiHateoasTest.php`
- ✓ `tests/unit/ApiResponseTest.php`
- ✓ `tests/unit/AppKeyTest.php`
- ✓ `tests/unit/BootstrapTest.php`
- ✓ `tests/unit/ConfigFileGenerationTest.php`
- ✓ `tests/unit/DownloadPageDataTest.php`
- ✓ `tests/unit/DownloadServiceTest.php`
- ✓ `tests/unit/DownloadSettingsTest.php`
- ✓ `tests/unit/DownloadUtilityTest.php`
- ✓ `tests/unit/FrontServiceTest.php`
- ✓ `tests/unit/GenerateOpenApiSpecTest.php`
- ✓ `tests/unit/GenerateRequestTest.php`
- ✓ `tests/unit/HandlerRegistryTest.php`
- ✓ `tests/unit/handlers/HandlerStructureTest.php`
- ✓ `tests/unit/handlers/PostHandlerTest.php`
- ✓ `tests/unit/I18nManagerTest.php`
- ✓ `tests/unit/ImageDisplayTest.php`
- ✓ `tests/unit/ImportUtilitiesTest.php`
- ✓ `tests/unit/InstallationTest.php`
- ✓ `tests/unit/LanguageSwitcherTest.php`
- ✓ `tests/unit/LocaleDetectorTest.php`
- ✓ `tests/unit/LocaleRouterTest.php`
- ✓ `tests/unit/MedooinFunctionsTest.php` (26 tests)
- ✓ `tests/unit/MembershipFunctionsTest.php` (26 tests)
- ✓ `tests/unit/NavigationI18nTest.php`
- ✓ `tests/unit/OpenApiSpecVerificationTest.php`
- ✓ `tests/unit/PageCacheTest.php`
- ✓ `tests/unit/PerformanceOptimizationTest.php`
- ✓ `tests/unit/PostControllerProtectedPostTest.php` (11 tests)
- ✓ `tests/unit/PostControllerValidationTest.php`
- ✓ `tests/unit/PostDaoSecurityTest.php`
- ✓ `tests/unit/PostDaoUpdateFixTest.php`
- ✓ `tests/unit/ProtectedPostRateLimitTest.php` (20 tests)
- ✓ `tests/unit/ProtectedPostTest.php` (11 tests)
- ✓ `tests/unit/RateLimiterTest.php`
- ✓ `tests/unit/ScriptlogCryptonizeTest.php`
- ✓ `tests/unit/SidebarNavigationTest.php`
- ✓ `tests/unit/ThemeI18nTest.php`
- ✓ `tests/unit/ThemeRendererTest.php`
- ✓ `tests/unit/ThemeUploadTest.php`
- ✓ `tests/unit/TranslationLoaderTest.php`

Additional unit tests live under `tests/unit/handlers/`, `tests/unit/validator/`, and `tests/unit/dto/`. API tests are under `tests/api/unit/` and `tests/api/integration/` (plus `tests/api/unit/dto/`), and a smoke test under `tests/smoke/`.

## 4. Static Analysis with PHPStan

PHPStan is a static analysis tool that finds bugs in your code without running it.

### Configuration Files

| File | Purpose |
|------|---------|
| `phpstan.neon` | Main configuration |
| `phpstan.baseline.neon` | Baseline of known issues to ignore |

### PHPStan Configuration

```neon
includes:
    - phpstan.baseline.neon

parameters:
    phpVersion: 70400

    paths:
        - lib/
        - index.php

    excludePaths:
        - lib/vendor/*
        - lib/core/HTMLPurifier/*
        - lib/core/ServiceException.php
        - tests/*

    bootstrapFiles:
        - tests/phpstan-bootstrap.php

    reportUnmatchedIgnoredErrors: false

    level: 0
```

### Key Settings

- **phpVersion**: Set to `70400` for PHP 7.4 compatibility
- **level**: `phpstan.neon` pins level 0, so a bare `phpstan analyse` runs at level 0. The `composer phpstan` script overrides to level 1 (CI gate); `composer phpstan:strict` overrides to level 5.
- **excludePaths**: Excludes vendor and third-party code (`lib/vendor/*`, `lib/core/HTMLPurifier/*`), the test suite, and `lib/core/ServiceException.php` (legacy exception currently kept out of the gate because its constructor discards the supplied `$code`)
- **bootstrapFiles**: Loads `tests/phpstan-bootstrap.php` before analysis

---

## 5. Running Tests

### PHPUnit Commands

```bash
# Run all tests (uses phpunit.xml: 5 test suites)
lib/vendor/bin/phpunit

# Run with full error reporting (E_ALL), as in local development
php -d error_reporting='E_ALL' lib/vendor/bin/phpunit

# Or via Composer
composer test

# Run with coverage (requires Xdebug with coverage mode enabled)
php -d xdebug.mode=coverage lib/vendor/bin/phpunit --coverage-html coverage

# Measured coverage: merge subprocess and bootstrap coverage (plan/COVERAGE_90_PERCENT_PLAN.md)
rm -rf build/coverage && mkdir -p build/coverage/children
XDEBUG_MODE=coverage SCRIPTLOG_CHILD_COVERAGE_DIR="$PWD/build/coverage/children" \
  php -d error_reporting='E_ALL' lib/vendor/bin/phpunit --configuration phpunit.xml \
  --coverage-php build/coverage/parent.cov
XDEBUG_MODE=coverage SCRIPTLOG_CHILD_COVERAGE_DIR="$PWD/build/coverage/children" \
  php tests/coverage/request-runner.php /
php bin/coverage-merge.php build/coverage/parent.cov build/coverage/children build/coverage/clover.xml
php bin/coverage-budget.php build/coverage/clover.xml

# Budget gate only (after a Clover report exists)
php bin/coverage-budget.php build/coverage/clover.xml --threshold=90

# Run specific test file
lib/vendor/bin/phpunit tests/EmailValidationTest.php

# Run tests matching pattern
lib/vendor/bin/phpunit --filter "EmailValidation"
```

### PHPStan Commands

```bash
# Run static analysis (level 1 via composer)
composer phpstan

# Run strict analysis (level 5)
composer phpstan:strict

# Run with memory limit (recommended)
lib/vendor/bin/phpstan analyse --memory-limit=1G

# Run with specific config
lib/vendor/bin/phpstan analyse --configuration=phpstan.neon

# Generate/update baseline
lib/vendor/bin/phpstan analyse --generate-baseline=phpstan.baseline.neon

# Increase analysis level for stricter checks
lib/vendor/bin/phpstan analyse -l 5
```

### Combined Run Script

Create a script to run both:

```bash
#!/bin/bash
echo "Running PHPUnit tests..."
lib/vendor/bin/phpunit

echo ""
echo "Running PHPStan static analysis..."
lib/vendor/bin/phpstan analyse --memory-limit=1G
```

### Smoke Tests (live server required)

`tests/smoke/` makes real HTTP requests against a running instance. It targets
`TEST_BASE_URL`, defaulting to `http://blogware.site` (`phpunit.xml` sets
`http://127.0.0.1:8099`):

```bash
# Start the app first, then point the smoke suite at it
php -S 127.0.0.1:8099 &
TEST_BASE_URL=http://127.0.0.1:8099 php -d error_reporting='E_ALL' lib/vendor/bin/phpunit tests/smoke
```

Without a server the tests **fail** with HTTP status 0; they do not skip. With
the built-in server running from the project root, 13 of 14 passed on
2026-12-10; `testExistingPostReturns200` additionally needs at least one
published post in the database. Smoke requests run in the server process, so
they add no `lib/` line coverage.

### Shell (BATS) Tests

Shell utilities are covered with [BATS](https://bats-core.readthedocs.io/) (requires `bats` on PATH):

```bash
# Unit tests for load-test.sh, siege-tui.sh and deepshit.sh (sandboxed HOME per test)
bats tests/bats

# Just the performance-profiler suite
bats tests/bats/deepshit.bats

# Include the opt-in end-to-end tests (spawn a local php -S fixture on a free port)
LOAD_TEST_E2E=1 bats tests/bats     # real ab + curl against a local fixture
SIEGE_TUI_E2E=1 bats tests/bats      # real siege against a local fixture

# Both opt-in suites at once
LOAD_TEST_E2E=1 SIEGE_TUI_E2E=1 bats tests/bats
```

The default run is fully mocked and hermetic. `load-test-helper.bash` puts stub
`ab`/`curl` binaries first on `PATH` (and keeps the pristine value in
`LT_REAL_PATH` for dependency-guard and end-to-end tests), while
`test_helper.bash` gives every `siege-tui.sh` test an isolated `HOME`.
`deepshit-helper.bash` goes further, because `deepshit.sh` edits the live
PHP-FPM config tree: it redirects `PHP_ETC_DIR`, `PROFILE_DIR`, `LOG_DIR` and
`XD_MODE_SCRIPT` into a per-test sandbox and puts command doubles for `sudo`,
`curl`, `systemctl`, `php`, `flatpak`, `ab` and `siege` first on `PATH`. Its
`ds_stripped_path` helper builds a PATH that cannot fall through to a tool the
host really has, which is what makes "flatpak is not installed" testable.
`ds_assert_no_real_system_access` is the tripwire: it fails if any delegated
`sudo` argv mentions `/etc/php`, `/var/log/xdebug` or `/home`.

| File | Tests | Subject |
|------|-------|---------|
| `tests/bats/load-test.bats` | 58 | `load-test.sh`: argument validation, weight/concurrency/request math, `ab` report parsing, CSV/metadata output, error-rate gating, warm-up, dry-run |
| `tests/bats/stress-test.bats` | 17 | `stress-test.sh`: argument validation, doubling/step ramp resolution, per-level run sizing, pooled-percentile stop conditions (SATURATED/BREAKING-POINT/COLLAPSED), CSV + metadata sidecar, strict pre-flight, connect-error taxonomy, dry-run |
| `tests/bats/spike-test.bats` | 21 | `spike-test.sh`: argument validation, spike-above-baseline sanity, baseline/spike/recovery cycle ordering, per-cycle absorb/recover verdicts (RESILIENT/NOT RESILIENT), pooled CI error gate, CSV + metadata sidecar, warm-up tolerance, dry-run |
| `tests/bats/soak-test.bats` | 24 | `soak-test.sh`: duration/cadence floors, fake-clock checkpoint loop, per-checkpoint CSV schema, first/last-third drift flags (THROUGHPUT-DRIFT down / LATENCY-DRIFT up), checkpoint sizing floors, abort durability, pooled CI error gate, dry-run |
| `tests/bats/siege-tui.bats` | 135 | `siege-tui.sh`: URL/header validation, config sanitising, workload generation, exact `siege` argv, results analysis, connectivity checks, TUI prompts, `run_scenario` exit-code mapping, CLI contract |
| `tests/bats/deepshit.bats` | 138 | `deepshit.sh`: option parsing and validation, every phase 0-6, `--all`/`--restore`/menu dispatch, endpoint matrix and per-request profile attribution, the 11-endpoint manifest, load-test authorization gate, drop-in install/rollback, result-tree layout, run-log audit trail, `--site-url` targeting, the required-`SITE_URL` contract, optional `XD_MODE_SCRIPT`, the committed executable bit, cross-invocation load-report discovery, trailing-slash normalisation, clean `die`/`ERR`-trap failure paths, plus unit tests of the lifted path builders, the `PHP_ETC_DIR` default, mtime watermark, profile poll and duration validator |

Totals: **394 tests**, all passing. The two `*_E2E` suites skip unless their
variable is set to `1`; everything else runs unconditionally.

The three performance-suite companions (`stress-test-helper.bash`,
`spike-test-helper.bash`, `soak-test-helper.bash`) follow the same hermetic
pattern as `load-test-helper.bash`: mocked `ab`/`curl` on a sandboxed PATH.
The soak helper additionally mocks `date` and `sleep` around a fake wall clock
(`$SOAK_FAKECLOCK`), so a `-d 60 -I 30` checkpoint soak runs instantly with
exact cadence math, and scripts per-call `ab` numbers through `AB_RPS_SEQ` /
`AB_P95_SEQ` (all three suites, since successive checkpoints/phases share
identical `-n`/`-c`).

Shell scripts are also linted with ShellCheck; `deepshit.sh` and
`tests/bats/load-test.sh` are both clean at severity `info`:

```bash
shellcheck -s bash deepshit.sh tests/bats/load-test.sh
```

Note that `bats` and ShellCheck are **not** wired into `.github/workflows/tests.yml`,
which currently runs only PHPUnit and PHPStan.

---

## 6. Test Database Setup

### Create Test Database

```bash
# Create test database
php tests/setup_test_db.php

# Or manually
mysql -u root -p -e "CREATE DATABASE blogware_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

### Test Database Configuration

Tests use a separate database (`blogware_test`) to avoid affecting production data.

Every PHPUnit run is pinned to this database by `tests/test-environment.php`.
The file runs before the application bootstrap and exports the values with
`putenv()` as well as `$_ENV`, so the API runner subprocesses and the built-in
PHP test server inherit the same settings. A local `.env` or `config.php` that
points at the live site (`blogwaredb`, or a database with a generated table
prefix) therefore cannot leak into a test run, and no manual config switching
is needed.

The forced defaults are:

```text
DB_HOST=localhost
DB_USER=blogwareuser
DB_PASS=userblogware
DB_NAME=blogware_test
DB_PORT=3306
DB_PREFIX=
```

Use `TEST_DB_HOST`, `TEST_DB_USER`, `TEST_DB_PASS`, `TEST_DB_NAME`,
`TEST_DB_PORT`, and `TEST_DB_PREFIX` only to select another **disposable** test
database. The runtime database name `blogwaredb` is rejected by the bootstrap.

```bash
# Create the test database manually (once)
mysql -u root -p -e "CREATE DATABASE blogware_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# Create/seed the test tables (idempotent)
php tests/setup_test_db.php
```

---

## 7. Writing Tests

### PHPUnit Test Structure

```php
<?php
use PHPUnit\Framework\TestCase;

class MyTest extends TestCase
{
    public function testSomething(): void
    {
        $this->assertTrue(true);
        $this->assertEquals(1, 1);
        $this->assertIsString('test');
    }
    
    public function testWithFunction(): void
    {
        if (function_exists('some_function')) {
            $result = some_function('input');
            $this->assertIsString($result);
        }
    }
}
```

### Best Practices

1. **Test one thing per method** - Each test should verify a single behavior
2. **Use descriptive names** - Method names should describe what is being tested
3. **Arrange-Act-Assert** - Structure tests with clear setup, action, and verification phases
4. **Mock external dependencies** - Use mocks for database, filesystem, etc.

### PHPStan Best Practices

1. **Fix errors incrementally** - Start with level 0, then increase gradually
2. **Update baseline regularly** - Run with `--generate-baseline` after significant changes
3. **Add type hints** - Improves both PHPStan analysis and code readability
4. **Document exceptions** - Use `@throws` PHPDoc tags for exceptions

---

## 8. CI/CD Integration

CI runs without any database or MySQL service. PHP unit tests and static
analysis run in `.github/workflows/tests.yml`; end-to-end browser tests run
via Playwright in `.github/workflows/playwright.yml`. Database-backed
Integration/Service suites are local-only (see section 6). A second job in
`tests.yml`, `console-cross-platform`, runs `tests/unit/Console` and
`php bin/scriptlog about --json` on Ubuntu, macOS, and Windows.

### GitHub Actions Workflow (`.github/workflows/tests.yml`)

```yaml
name: Tests

on:
  push:
    branches: [ main ]
  pull_request:
    branches: [ main ]
  workflow_dispatch:

jobs:
  test:
    runs-on: ubuntu-latest

    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.1'
          extensions: pdo, pdo_mysql, mbstring, json, curl, gd, fileinfo, openssl
          tools: composer:v2

      - name: Install dependencies
        run: composer install --no-interaction --prefer-dist --ignore-platform-reqs
        env:
          COMPOSER_PLATFORM_CHECK: 'false'

      - name: Run Unit Tests (no database required)
        run: lib/vendor/bin/phpunit --configuration phpunit.xml --testsuite "Unit Tests" --no-coverage --colors=never

      - name: Run PHPStan
        run: composer phpstan

  console-cross-platform:
    name: Console CLI (${{ matrix.os }})
    runs-on: ${{ matrix.os }}
    strategy:
      fail-fast: false
      matrix:
        os: [ubuntu-latest, macos-latest, windows-latest]

    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.1'
          extensions: pdo, pdo_mysql, mbstring, json, curl, gd, fileinfo, openssl
          tools: composer:v2

      - name: Install dependencies
        run: composer install --no-interaction --prefer-dist --ignore-platform-reqs
        env:
          COMPOSER_PLATFORM_CHECK: 'false'

      - name: Run CLI Console Unit Tests (no database required)
        run: php lib/vendor/bin/phpunit --configuration phpunit.xml --no-coverage --colors=never tests/unit/Console

      - name: Smoke test CLI entry point
        run: php bin/scriptlog about --json
```

> The coverage budget gate (`bin/coverage-budget.php`) is not wired into CI
> yet; it is part of the 90% plan's Definition of Done.

End-to-end tests run separately via Playwright (`.github/workflows/playwright.yml`):

```yaml
      - name: Install Playwright Browsers
        run: npx playwright install --with-deps

      - name: Run Playwright tests
        run: npx playwright test
```

> **Playwright Test Agents (planner → generator → healer):** full workflow in [PLAYWRIGHT_AGENTS_GUIDE.md](PLAYWRIGHT_AGENTS_GUIDE.md).

### Pre-commit Hook

The repository ships a pre-commit hook at `.githooks/pre-commit`. Enable it after clone:

```bash
git config core.hooksPath .githooks
```

The hook enforces:

- No `.sql` files or unexpected non-directory files under `lib/` (SQL belongs in `install/`)
- PHP 7.4 backward compatibility via the PHPCompatibility sniff (`phpcs-compatibility.xml`) on every staged PHP file
- It blocks commits that use PHP 8.0+ features or rely on changed defaults (e.g. `html_entity_decode()` flags changed in PHP 8.1)

Do not bypass with `git commit --no-verify`.

---

## Troubleshooting

### PHPUnit Issues

| Issue | Solution |
|-------|----------|
| Tests fail with "Database not found" | Run `php tests/setup_test_db.php`, or create the `blogware_test` database manually |
| Integration tests skip unexpectedly | Ensure `Registry::set('dbc', ...)` is called in setUpBeforeClass for DAO-dependent tests |
| Xdebug required for coverage | Install Xdebug or skip coverage with `--no-coverage` |
| DAO locale/lang_code too long | Keep test locale values ≤ 10 chars for VARCHAR(10) columns |
| PHPUnit deprecation noise on PHP 8.5 | Run with `php -d error_reporting='E_ALL' lib/vendor/bin/phpunit` |

### PHPStan Issues

| Issue | Solution |
|-------|----------|
| Memory limit exceeded | Run with `--memory-limit=1G` |
| Too many errors | Use baseline or increase level gradually |
| False positives | Add to ignoreErrors in phpstan.neon |
| Missing bleedingEdge.neon | Remove from includes in phpstan.neon |

---

## Additional Resources

- [PHPUnit Documentation](https://phpunit.readthedocs.io/)
- [PHPStan Documentation](https://phpstan.org/user-guide/getting-started)
- [PHPStan Configuration Reference](https://phpstan.org/config-reference)

---

*Last Updated: December 2026 | Version 1.16.1*
