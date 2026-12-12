import { defineConfig, devices } from '@playwright/test';

/**
 * Read environment variables from file.
 * https://github.com/motdotla/dotenv
 */
// import dotenv from 'dotenv';
// import path from 'path';
// dotenv.config({ path: path.resolve(__dirname, '.env') });

/**
 * See https://playwright.dev/docs/test-configuration.
 */
export default defineConfig({
  testDir: './e2e',
  /* The TastyBites and RestoBlog theme suites own their own configs (theme
     flip + fixtures, see playwright.tastybites.config.ts and
     playwright.restoblog.config.js) and must not run against this default
     config's "blog" baseline. The installer suite likewise owns
     playwright.installer.config.ts with its own two throw-away servers; its
     copies do not exist under this config. The dispatcher-misconfig suite owns
     playwright.dispatcher-misconfig.config.ts and serves a deliberately broken
     config/DB copy on its own port. */
  testIgnore: ['**/tastybites/**', '**/restoblog/**', '**/installer/**', '**/dispatcher-misconfig/**'],
  /* Run tests in files in parallel */
  fullyParallel: true,
  /* Fail the build on CI if you accidentally left test.only in the source code. */
  forbidOnly: !!process.env.CI,
  /* Retry on CI only */
  retries: process.env.CI ? 2 : 0,
  /* Opt out of parallel tests: the e2e suite shares one database and the GDPR
   * fixtures re-seed shared tables, so files must run serially (see
   * e2e/gdpr-fixtures.ts). Parallel workers race each other's reseeds.
   */
  workers: 1,
  /* Reporter to use. See https://playwright.dev/docs/test-reporters */
  reporter: 'html',
  /* Shared settings for all the projects below. See https://playwright.dev/docs/api/class-testoptions. */
  use: {
    /* Base URL to use in actions like `await page.goto('')`. */
    // baseURL: 'http://localhost:3000',

    /* Collect trace when retrying the failed test. See https://playwright.dev/docs/trace-viewer */
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
  },

  /* Configure projects for major browsers */
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },

    {
      name: 'firefox',
      use: { ...devices['Desktop Firefox'] },
    },

    {
      name: 'webkit',
      use: { ...devices['Desktop Safari'] },
    },

    /* Test against mobile viewports. */
    // {
    //   name: 'Mobile Chrome',
    //   use: { ...devices['Pixel 5'] },
    // },
    // {
    //   name: 'Mobile Safari',
    //   use: { ...devices['iPhone 12'] },
    // },

    /* Test against branded browsers. */
    // {
    //   name: 'Microsoft Edge',
    //   use: { ...devices['Desktop Edge'], channel: 'msedge' },
    // },
    // {
    //   name: 'Google Chrome',
    //   use: { ...devices['Desktop Chrome'], channel: 'chrome' },
    // },
  ],

  /* Run your local dev server before starting the tests */
  webServer: {
    command: 'php -S 127.0.0.1:8099 e2e/router.php',
    url: 'http://127.0.0.1:8099/admin/login.php',
    timeout: 120_000,
    reuseExistingServer: !process.env.CI,
    // The PHP built-in server is single-threaded by default; webkit keeps
    // multiple parallel connections open so a page's "load" event never fires
    // under serial asset serving. Give the test server several workers.
    env: { PHP_CLI_SERVER_WORKERS: '4' },
  },
});
