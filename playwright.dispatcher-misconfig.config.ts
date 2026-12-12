import { defineConfig, devices } from '@playwright/test';

/**
 * Isolated Playwright config for the dispatcher-misconfiguration regression.
 *
 * This suite reproduces a real ops failure mode: `config.php`/`.env` exist but
 * point at an EMPTY database/prefix (no Scriptlog schema). The front controller
 * must return a self-contained 503 page instead of a redirect loop/fatal.
 *
 * It runs against a throw-away copy of the app prepared by
 * e2e/dispatcher-misconfig/prepare.mjs and served on its own port/database.
 * It must never run with the default Playwright suite or share blogware_e2e.
 *
 * Run:
 *   npx playwright test --config=playwright.dispatcher-misconfig.config.ts
 */
export default defineConfig({
  testDir: './e2e/dispatcher-misconfig',
  testMatch: '**/*.spec.ts',
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  timeout: 60_000,
  reporter: [['html', { outputFolder: 'playwright-report/dispatcher-misconfig', open: 'never' }]],
  use: {
    baseURL: process.env.SCRIPTLOG_E2E_MISCONFIG_BASE_URL || 'http://127.0.0.1:8096',
    trace: 'retain-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
  webServer: {
    command:
      'node e2e/dispatcher-misconfig/prepare.mjs && php -S 127.0.0.1:8096 -d variables_order=EGPCS -d display_errors=1 -t .playwright-installer/dispatcher-misconfig e2e/installer/router.php',
    // Readiness probe: the whole point of this fixture is that the front
    // controller answers 503 (not a "ready" status for Playwright), so wait on
    // a static file written by prepare.mjs instead.
    url: 'http://127.0.0.1:8096/e2e-health.txt',
    reuseExistingServer: false,
    timeout: 300_000,
    env: {
      SCRIPTLOG_E2E_BASE: '',
      SCRIPTLOG_E2E_DB_HOST: process.env.SCRIPTLOG_E2E_DB_HOST || '127.0.0.1',
      SCRIPTLOG_E2E_DB_PORT: process.env.SCRIPTLOG_E2E_DB_PORT || '3306',
      SCRIPTLOG_E2E_DB_USER: process.env.SCRIPTLOG_E2E_DB_USER || 'blogwareuser',
      SCRIPTLOG_E2E_DB_PASS: process.env.SCRIPTLOG_E2E_DB_PASS || 'userblogware',
    },
  },
});
