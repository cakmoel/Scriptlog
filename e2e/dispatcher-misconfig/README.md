# Dispatcher misconfiguration end-to-end suite

Browser regression for the failure mode where `config.php` / `.env` exist but
point at an **empty or mismatched database/prefix** (no initialized Scriptlog
schema). The front controller must answer with the self-contained
`503 Service Unavailable` page from `lib/utility/dispatcher-unavailable.php`,
never a redirect loop or a fatal error.

| Target | URL | Application copy | Database |
|--------|-----|------------------|----------|
| dispatcher misconfig | `http://127.0.0.1:8096/` | `.playwright-installer/dispatcher-misconfig` | `blogware_e2e_dispatcher_misconfig` (empty) |

The fixture copy gets a deliberately broken `config.php` + `.env` (empty
database, non-matching `mis_` prefix), so every application request fails
bootstrap. Playwright's webServer readiness probe targets a static
`e2e-health.txt` file because the app itself answers 503 by design.

## Run

```bash
npm run test:e2e:dispatcher-misconfig
# or
npx playwright test --config=playwright.dispatcher-misconfig.config.ts
```

Reports land in `playwright-report/dispatcher-misconfig/`.

## Prerequisites

- PHP CLI 7.4+
- MySQL/MariaDB reachable with a user allowed to create databases (defaults to
  the local `blogwareuser` / `userblogware` pair)
- Playwright browsers: `npx playwright install chromium`

## Overrides

| Variable | Default | Purpose |
|----------|---------|---------|
| `SCRIPTLOG_E2E_PHP` | `php` | PHP binary used for the database reset |
| `SCRIPTLOG_E2E_DB_HOST` | `127.0.0.1` | Database host |
| `SCRIPTLOG_E2E_DB_PORT` | `3306` | Database port |
| `SCRIPTLOG_E2E_DB_USER` | `blogwareuser` | Database user |
| `SCRIPTLOG_E2E_DB_PASS` | `userblogware` | Database password |
| `SCRIPTLOG_E2E_DB_MISCONFIG_NAME` | `blogware_e2e_dispatcher_misconfig` | Empty database used by the fixture |
| `SCRIPTLOG_E2E_DB_MISCONFIG_PREFIX` | `mis_` | Deliberately non-matching table prefix |
| `SCRIPTLOG_E2E_MISCONFIG_BASE_URL` | `http://127.0.0.1:8096` | Application URL written into the fixture config |

This suite owns its own port, database and config; it never touches
`blogware_e2e`, the working tree's `config.php`, or the main Playwright suite
(`playwright.config.ts` ignores `e2e/dispatcher-misconfig/**`).
