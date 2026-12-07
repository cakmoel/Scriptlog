// @ts-check
import { defineConfig, devices } from '@playwright/test';

/**
 * Installer end-to-end suite.
 *
 * Unlike the main e2e config (playwright.config.js), which points at an
 * already-installed tree in the document root, this config runs two throw-away
 * copies of the application through the real installation wizard:
 *
 *   http://127.0.0.1:8097/          root install      (document root = app)
 *   http://127.0.0.1:8098/weblog/   sub-directory     (app under /weblog)
 *
 * Each webServer command prepares its own copy and database first (see
 * e2e/installer/prepare.mjs), so the two installs never share files or tables
 * and the working tree itself is never modified.
 *
 * Run with:
 *   npm run test:e2e:install
 *
 * See e2e/installer/README.md for prerequisites and overrides.
 */
export default defineConfig({
  testDir: './e2e/installer',

  /* The two targets append to their own copy and database; serialising keeps
     the run deterministic and mirrors how a first-time user installs once. */
  fullyParallel: false,
  workers: 1,

  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,

  /* Copying the tree plus two full wizard runs; browsers are fast, disk is not. */
  timeout: 180_000,

  reporter: [['html', { outputFolder: 'playwright-report/installer', open: 'never' }]],

  use: {
    trace: 'retain-on-failure',
  },

  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],

  webServer: [
    {
      command:
        'node e2e/installer/prepare.mjs root && php -S 127.0.0.1:8097 -d variables_order=EGPCS -d display_errors=1 -t .playwright-installer/root e2e/installer/router.php',
      url: 'http://127.0.0.1:8097/',
      reuseExistingServer: false,
      timeout: 300_000,
      env: {
        SCRIPTLOG_E2E_BASE: '',
      },
    },
    {
      command:
        'node e2e/installer/prepare.mjs sub && php -S 127.0.0.1:8098 -d variables_order=EGPCS -d display_errors=1 -t .playwright-installer/sub e2e/installer/router.php',
      url: 'http://127.0.0.1:8098/weblog/',
      reuseExistingServer: false,
      timeout: 300_000,
      env: {
        SCRIPTLOG_E2E_BASE: '/weblog',
      },
    },
  ],
});
