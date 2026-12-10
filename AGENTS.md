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
