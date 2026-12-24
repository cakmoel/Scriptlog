# Remediation Status - Blogware Security Audit (December 2026)

**Status date:** 6 December 2026 (updated 24 December 2026 for `media/delete-idor`)
**Audit snapshot:** source ref `c1815efe5` (`REPORT.md`, `findings.json`, `FINDINGS-DETAIL.md`, `NEEDS-VALIDATION.md` remain the as-audited record)
**Fix commits:** `87a8328d9`, `1fc7b36a8`, `0c3f6eb62`, `e2191c58a`, `a0989b953`, `2e3d56669`

Each status below was re-checked against the current source at HEAD, not taken from commit messages alone.

## Summary

| Group | Total in audit | Fixed | Open |
|---|---|---|---|
| Confirmed findings | 27 | 11 | 16 |
| Needs validation | 4 | 1 | 3 |

## Fixed and verified

| Fingerprint | Severity | Commit | Fix | Verification at HEAD |
|---|---|---|---|---|
| `users/profile-update-idor` | high | `87a8328d9` | Self-service profile update ignores `POST user_id` and targets the session profile. | `lib/controller/UserController.php:683` uses `(int) $getProfile['ID']`; `user_id` was removed from the filter list. |
| `users/profile-delete-idor` | high | `87a8328d9` | Profile deletion targets the session profile; the actor-dependent ID-1 guard is no longer the only protection. | `lib/controller/UserController.php:893` uses `(int) $getProfile['ID']`; `processProfileDeletion()` no longer reads request data. |
| `posts/edit-delete-idor` | high | `87a8328d9` | Non-administrators may only mutate their own posts (admin UI and API); the URL-resolved post ID is authoritative over the hidden POST field. | `lib/controller/PostController.php:161,244` call `assertPostMutationAllowed()` (defined at `:268`); `lib/service/PostApplicationService.php:143` uses `setPostId((int)$id)`; `lib/controller/api/PostsApiController.php` compares `post_author` with the API actor for non-administrators. |
| `themes/directory-path-traversal` | high | `87a8328d9` | Theme directory names are allow-listed and resolved with `realpath()` containment before any recursive delete or `theme.ini` write. | `lib/service/ThemeService.php:249,493` call `resolveThemeDirectoryPath()` (defined at `:511`); `setThemeDirectory()` rejects non-`[A-Za-z0-9_-]` values; `ThemeController::isValidThemeDirectory()` is enforced on submit. |
| `admin/state-changing-get-no-csrf` | medium | `e2191c58a` | Destructive GET actions require a per-session action token; all triggering UI links carry it. | `lib/utility/csrf-defender.php` adds `admin_action_token()` / `verify_admin_action_token()`; `admin/request.php:57-62` rejects tokenless GETs; `lib/handler/admin/user/DeleteUserCmd.php:44` guards the admin branch; ~18 UI links updated. |
| `posts/private-visibility-querystring` | medium | `1fc7b36a8` | Query-string single-post path and the template re-query require `post_visibility IN ('public','protected')`. | `lib/service/FrontService.php:351`; `lib/model/PostModel.php:175`. |
| `api/query-private-posts` | medium | `1fc7b36a8` | Public search API filters to public posts only. | `lib/dao/PostDao.php:searchPostsApi()` adds `post_visibility = 'public'` to both branches. |
| `api/comments-email-disclosure` | medium | `0c3f6eb62` | Public comment DTO no longer serializes commenter email. | `lib/dto/api/CommentApiDto.php` author object contains only `name`; `tests/api/unit/dto/CommentApiDtoTest.php` asserts the key is absent. |
| `api/languages-update-sqli` | medium | `0c3f6eb62` | Language updates allow-list column names and accept scalars only; the DB wrapper rejects non-identifier keys. | `lib/service/LanguageService.php:77-93`; `lib/core/Db.php:349` throws on invalid identifiers. |
| `sanitize/htmlawed-no-safe-mode` | medium | `0c3f6eb62` | htmLawed runs in safe mode, and page renderers decode before sanitizing (blog, restoblog, tastybites; valdur was already correct). | `lib/utility/sanitize-post-content.php:99`; `public/themes/blog/functions-post.php:500`; `public/themes/restoblog/functions-post.php:526`; `public/themes/tastybites/page.php:21`. |
| `media/delete-idor` | medium | `a0989b953`, `2e3d56669` | `MediaService::removeMedia()` calls `assertMediaMutationAllowed()`; controller and sibling media-cleanup paths use the shared owner-or-privileged-role predicate; upload endpoints persist role level in `media_user`. | `lib/service/MediaService.php:429,548`; `lib/controller/MediaController.php:337,624`; `lib/service/PostService.php:601,741`; `lib/service/PageService.php:475`; `admin/media-upload.php:134`; `lib/controller/api/MediaApiController.php:148`; regression tests in `tests/unit/MediaAuthorizationTest.php`. |
| `install/setup-db-inverted-table-check` | needs validation | `0c3f6eb62` | The table-existence helper reports existence truthfully, restoring the installer lock, and admin creation is refused while any user account exists. | `install/include/setup.php:215` returns `is_table_exists()`; `install/setup-db.php:197-207` adds the existing-account guard. The `is_writable` gate at `:135` is unchanged. |

## Open

These findings are unchanged in current source (re-checked at HEAD).

| Fingerprint | Severity | Note |
|---|---|---|
| `i18n/translation-cache-path-traversal` | medium | `lang` is still unvalidated (`lib/controller/TranslationController.php:261`); the CSRF token added to the link does not stop a manager from calling the action directly. |
| `auth/reset-token-replay` | medium | Reset key still has no expiry/single-use and the CSRF failure still does not abort the update. |
| `auth/cookie-single-factor` | medium | `Authentication::accessLevel()` and `MediaApiController` still trust `scriptlog_auth` alone. |
| `auth/stale-session-role` | medium | Role/ban state is still read from the session. |
| `auth/remember-token-not-revoked` | low | Logout still deletes only `is_expired = 1` tokens. |
| `auth/remember-me-no-session-regenerate` | low | Remember-me login still does not rotate the session ID. |
| `auth/login-attempt-cross-component` | low | API attempts still share the admin lockout counter. |
| `api/key-bcrypt-pre-rate-limit` | low | Key verification still runs before rate limiting. |
| `api/csrf-token-cacheable` | low | The CSRF token response is still publicly cacheable. |
| `api/exception-message-leak` | low | `ApiRouter` still returns raw exception messages. |
| `auth/lost-password-enumeration` | low | The lost-password form still reveals account existence. |
| `comments/api-ip-spoof` | low | The API comment path still trusts `X-Forwarded-For`. |
| `comments/fetch-nonpublic-posts` | low | `fetch-comments.php` still serves comments for non-public posts. |
| `frontend/locale-switch-csrf` | low | Locale switching is still a tokenless GET. |
| `sitemap/unauthenticated-regeneration` | low | `sitemap.php` still deletes/regenerates on an anonymous GET. |
| `auth/new-user-password-email` | informational | The welcome mail still includes the chosen password. |
| `media/api-upload-client-extension` | needs validation | Extension still comes from the client filename; exposure depends on `fileinfo` and web-server PHP policy. |
| `auth/login-timing-enumeration` | needs validation | Not measured. |
| `admin/comment-moderation-idor` | needs validation | Depends on the intended scope of the author role for moderation. |

## Verification of the fix commits

Each fix commit was gated with: `php -l` on every changed file, the PHP 7.4 compatibility sniff, `composer phpstan` (no errors), `composer psalm` (no errors), and the Unit Tests suite (1,849 tests, 12,455 assertions, 0 failures). Regression tests were added for the theme path guard and the authoritative post ID source; the comment DTO test now pins the removed email field.

The media ownership fixes (`a0989b953`, `2e3d56669`) were gated with `php -l`, `composer compat`, `composer phpstan`, `composer psalm`, `tests/unit/MediaAuthorizationTest.php` (15 tests), `tests/unit/MediaControllerTest.php` (4 tests), `tests/service/MediaServiceTest.php` (15 tests), and `tests/api/unit/MediaApiControllerTest.php` (3 tests). `ApiAuth::getUserLogin()` is retained as a public accessor and recorded in `psalm-baseline.xml` after the API upload path stopped needing it internally.

## What is not claimed

- The fixes were verified by source review and the existing test suite, not by live exploitation against a running instance.
- Fixing a finding does not invalidate its audit record: `findings.json` keeps the original severity and evidence for the audited source ref.
- The open items above remain in scope for a future remediation pass.
