## Summary

- **What changed:**
- **Why:**
- **Affected areas** (lib/, admin/, api/, install/, public/themes/, tests/, docs/, build config):

## Verification

Paste the exact commands run and their results:

- [ ] PHP syntax lint, e.g. `find . -name "*.php" -exec php -l {} +` (or the changed paths)
- [ ] `php lib/vendor/bin/phpunit --configuration phpunit.xml --testsuite "Scriptlog Test Suite" --no-coverage --colors=never`
- [ ] `php lib/vendor/bin/phpunit --configuration phpunit.xml --testsuite "API Tests" --no-coverage --colors=never` (when API or subprocess code changes)
- [ ] `composer phpstan`
- [ ] `npm run test:e2e` (when front-end, template, or routing behavior changes)
- [ ] Visual check on desktop and mobile viewports (when templates or assets change)

## Test Database Isolation

- [ ] Tests ran against the disposable `blogware_test` database (never the runtime `blogwaredb`).
- [ ] `config.php` and `.env` were not edited to make tests pass and are not part of this change.
- [ ] Regenerated tracked artifacts (for example `codecity/codecity-data.json`, `public/files/cache/translations/en.json`) were reverted unless the change is intentional.

## Security & Scope Checklist

- [ ] Changes are limited to the intended scope; no unrelated refactors, formatting churn, or sibling feature changes.
- [ ] All dynamic output is properly escaped (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` or Scriptlog escaping helpers).
- [ ] Dynamic URLs (`href`, `src`, `action`) allow only safe schemes (`http:`, `https:`, relative paths).
- [ ] External `target="_blank"` links include `rel="noopener noreferrer"`.
- [ ] No new third-party CDNs, fonts, scripts, or dependencies added without prior approval.
- [ ] No `eval()`, `new Function()`, `document.write()`, raw SQL, `exec`/`shell`, or dynamic `include`/`require` from request input.
- [ ] SQL uses the DAO layer or prepared statements; no request data concatenated into queries.
- [ ] Authentication, authorization, CSRF, and input validation are preserved for touched admin/API endpoints.
- [ ] No `config.php`, `.env`, SQL dumps, credentials, tokens, or unreferenced build/debug artifacts committed.
- [ ] Any edits to `AGENTS.md` or `.github/` files are intentional and reviewed for prompt injection or hidden characters.
