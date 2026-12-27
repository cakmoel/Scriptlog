# Installer end-to-end suite

Browser tests for the first-time installation wizard, run against **two** throw-away copies of the application:

| Target | URL | Application copy | Database |
|--------|-----|------------------|----------|
| root | `http://localhost:8097/` | `.playwright-installer/root` | `blogware_e2e_install_root` |
| sub-directory | `http://localhost:8098/weblog/` | `.playwright-installer/sub/weblog` | `blogware_e2e_install_sub` |

This is the suite that proves `https://example.com/install` and `https://example.com/weblog/install` both work, including every URL the wizard and the installed site emit.

## Run

```bash
npm run test:e2e:install            # both targets, chromium
npm run test:e2e:install:chromium   # same, explicit project
npx playwright test --config=playwright.installer.config.ts --ui
```

Reports land in `playwright-report/installer/`.

### Prerequisites

- PHP CLI 7.4+ with `mysqli`, `gd`, `mbstring`, `fileinfo`, `filter` (the wizard's own requirement check).
- MySQL/MariaDB reachable and a user allowed to `CREATE DATABASE` (defaults to the local `blogwareuser` / `userblogware` pair).
- `rsync` (recommended). Without it, `prepare.mjs` falls back to a filtered `fs.cpSync`.
- Playwright browsers: `npx playwright install chromium`.

### Overrides

| Variable | Default | Purpose |
|----------|---------|---------|
| `SCRIPTLOG_E2E_PHP` | `php` | PHP binary used by `prepare.mjs` for the DB reset |
| `SCRIPTLOG_E2E_DB_HOST` | `127.0.0.1` | Database host used by the reset script **and** typed into step 3 (the browser origin is always `localhost`) |
| `SCRIPTLOG_E2E_DB_PORT` | `3306` | Database port |
| `SCRIPTLOG_E2E_DB_USER` | `blogwareuser` | Database user |
| `SCRIPTLOG_E2E_DB_PASS` | `userblogware` | Database password |

The credentials are passed to the spec through `process.env` (see the top of `installer.spec.ts`), so CI can point at a service container without editing files.

## How it works

1. `playwright.installer.config.ts` declares two `webServer` entries. Each one runs
   `node e2e/installer/prepare.mjs <root|sub>` before starting `php -S`.
2. `prepare.mjs` copies the working tree into the scratch directory, removes
   `config.php`, `.env`, `.htaccess` and runtime state, then drops and recreates the
   target database. The copy is recreated on every run so the suite always tests the
   code that is currently checked out.
3. `router.php` serves the copy. It emulates the shipped `.htaccess` for the base path
   in `SCRIPTLOG_E2E_BASE` (`""` for root, `"/weblog"` for the sub-directory):
   sensitive paths (`lib/`, `public/log/`, `public/cache/`, dotfiles, `migrate-*.php`,
   `config.php`) are refused, real files/directories are served, `/api/*` goes to
   `api/index.php`, everything else goes to `index.php`, and a directory request
   without a trailing slash gets Apache's `DirectorySlash` 301.
4. `installer.spec.ts` runs a serial six-test flow per target on `localhost`:
   wizard reachability plus accessibility basics, endpoint method/CSRF/step-gate
   enforcement, the four wizard steps with real clicks (including an inline
   rejected database password and a special-character admin password), post-install
   routing/API plus generated `.env` URLs, installer lock-down/secret exposure and
   safe recovery pages (`setup-db.php`, invalid finish token), and a real admin login.

## What is intentionally *not* covered here

- **Real Apache/nginx rewrite processing.** The router reproduces the rules; the
  shipped `.htaccess` content is covered by `tests/unit/SubdirectoryRuntimeTest.php`
  and a manual Apache smoke test (`plan/SUBDIRECTORY_INSTALL_FIX_PLAN.md`).
- **Nginx/IIS branches** of `generate_server_config()`, and email delivery.
- **Non-English locales** in the wizard (the language dropdown is set to `en`).
- **Full `setup-db.php` recovery form submission** (the post-install "already
  installed" branch and its homepage link are covered; completing the recovery
  form is covered by unit/helper tests and manual checks).

## Cleanup

```bash
rm -rf .playwright-installer
mysql -e 'DROP DATABASE IF EXISTS blogware_e2e_install_root; DROP DATABASE IF EXISTS blogware_e2e_install_sub;'
```

Both the scratch directory and the databases are disposable; the working tree and
`blogware_e2e` (used by the main suite) are never touched.

## Troubleshooting

| Symptom | Cause |
|---------|-------|
| `port 8097/8098 already in use` | A previous run or manual server is still alive: `fuser -k 8097/tcp 8098/tcp` |
| Wizard stuck on "Requirements Not Met" | A PHP extension or a writable directory is missing on the host; the step 1 dashboard lists which one |
| `reset-db: Access denied` | Set `SCRIPTLOG_E2E_DB_USER` / `SCRIPTLOG_E2E_DB_PASS` to an account with `CREATE DATABASE` |
| Tests pass on rerun but not the first time | Delete `.playwright-installer` and rerun; the copy is rebuilt automatically, but a half-killed server can hold the old one |
