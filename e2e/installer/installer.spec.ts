import fs from 'node:fs';
import path from 'node:path';
import { expect, test, type Page } from '@playwright/test';

/**
 * Browser installation wizard, exercised twice on localhost: once at the
 * document root (http://localhost:8097/) and once in a sub-directory
 * (http://localhost:8098/weblog/).
 *
 * The two targets come from playwright.installer.config.ts, whose webServer
 * commands build a fresh uninstalled copy and empty database for each target.
 * Every assertion therefore covers the real first-time-user flow rather than a
 * pre-seeded fixture.
 *
 * Ordering matters: the wizard disables install/index.php when it finishes, so
 * post-install assertions live in later tests of the same serial describe.
 */

const DB_HOST = process.env.SCRIPTLOG_E2E_DB_HOST ?? '127.0.0.1';
const DB_PORT = process.env.SCRIPTLOG_E2E_DB_PORT ?? '3306';
const DB_USER = process.env.SCRIPTLOG_E2E_DB_USER ?? 'blogwareuser';
const DB_PASS = process.env.SCRIPTLOG_E2E_DB_PASS ?? 'userblogware';

/* The installer enforces 8-20 alphanumerics/dots/underscores for the login and
   a mixed-case, digit and symbol password. The password deliberately contains
   characters that HTML escaping would corrupt if applied before hashing. */
const ADMIN_USERNAME = 'administrator';
const ADMIN_PASSWORD = 'Installer#2026&<Safe>';
const ADMIN_EMAIL = 'installer@example.com';

interface InstallTarget {
  /** Human readable target name used in test titles. */
  readonly name: string;
  /** Scheme, host and port, e.g. http://localhost:8098 */
  readonly origin: string;
  /** Application base path relative to the document root ('' or '/weblog'). */
  readonly basePath: string;
  /** Scratch application copy relative to the repository root. */
  readonly appDir: string;
  /** Database prepared by e2e/installer/prepare.mjs for this target. */
  readonly database: string;
  /** Table prefix typed into step 3. */
  readonly tablePrefix: string;
}

const TARGETS: readonly InstallTarget[] = [
  {
    name: 'root install on localhost',
    origin: 'http://localhost:8097',
    basePath: '',
    appDir: '.playwright-installer/root',
    database: 'blogware_e2e_install_root',
    tablePrefix: 'rootinstall_',
  },
  {
    name: 'sub-directory install on localhost',
    origin: 'http://localhost:8098',
    basePath: '/weblog',
    appDir: '.playwright-installer/sub/weblog',
    database: 'blogware_e2e_install_sub',
    tablePrefix: 'subinstall_',
  },
];

/**
 * Build an absolute URL for a target.
 *
 * @param target Install target.
 * @param path Path inside the application (starts with "/").
 * @returns Absolute URL.
 */
function urlOf(target: InstallTarget, path: string): string {
  return `${target.origin}${target.basePath}${path}`;
}

/**
 * Pathname a successful request should end at. The install root keeps its
 * trailing slash ("/" or "/weblog/").
 *
 * @param target Install target.
 * @param path Requested path inside the application.
 * @returns Expected pathname.
 */
function expectedPathname(target: InstallTarget, path: string): string {
  if (path === '/') {
    return `${target.basePath}/`;
  }

  return `${target.basePath}${path}`;
}

/**
 * Click a button with a real user click (actionability + moving-element checks).
 *
 * @param page Playwright page.
 * @param name Accessible button name.
 * @returns Promise resolving after the click.
 */
function clickButton(page: Page, name: RegExp): Promise<void> {
  return page.getByRole('button', { name }).click();
}

for (const target of TARGETS) {
  test.describe.serial(`${target.name} (${target.basePath || '/'})`, () => {
    test.use({ baseURL: target.origin + target.basePath });

    test('sends an uninstalled site to the wizard inside its base path with accessible controls', async ({ page }) => {
      const failedResources: string[] = [];

      page.on('response', (response) => {
        let origin = '';

        try {
          origin = new URL(response.url()).origin;
        } catch {
          return;
        }

        if (origin === target.origin && response.status() >= 400) {
          failedResources.push(`${response.status()} ${response.url()}`);
        }
      });

      const response = await page.goto(urlOf(target, '/'));

      expect(response?.status()).toBe(200);
      await expect(page).toHaveURL(`${target.origin}${target.basePath}/install/`);
      expect(new URL(page.url()).pathname).toBe(`${target.basePath}/install/`);

      /* The wizard must post back to itself, not to the document root. */
      await expect(page.locator('#installForm')).toHaveAttribute(
        'action',
        urlOf(target, '/install/'),
      );

      /* With a fresh session the wizard records step 1 as reached and opens on
         step 2 ("Preferences"). Landing on step 2 therefore proves both that
         the base path is right and that are_all_requirements_met() passed. */
      await expect(page.locator('#step-2')).toBeVisible();
      await expect(page.locator('#step-1')).toBeHidden();
      await expect(page.locator('#step-4')).toBeHidden();

      /* Accessibility basics: landmarks, progress list semantics, labelled
         language select and a stateful theme toggle button. */
      await expect(page.locator('main#main-content')).toBeVisible();
      await expect(page.getByRole('link', { name: 'Skip to main content' })).toHaveAttribute('href', '#main-content');
      await expect(page.locator('.step-container')).toHaveJSProperty('tagName', 'OL');
      await expect(page.locator('#step-marker-2')).toHaveAttribute('aria-current', 'step');
      await expect(page.getByLabel('Choose your preferred language')).toBeVisible();

      const themeToggle = page.getByRole('button', { name: /Switch to dark mode|Switch to light mode/ });
      await expect(themeToggle).toHaveAttribute('aria-pressed', 'false');
      await themeToggle.click();
      await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
      await expect(themeToggle).toHaveAttribute('aria-pressed', 'true');
      await themeToggle.click();
      await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');

      /* Catches base-path regressions in the installer's CSS/JS/image URLs. */
      expect(failedResources).toEqual([]);
    });

    test('enforces endpoint methods, CSRF tokens and server-side step gates', async ({ page }) => {
      const api = page.context().request;

      await page.goto(urlOf(target, '/install/'));
      await expect(page.locator('#step-2')).toBeVisible();

      const csrf = await page.locator('input[name="csrf_token"]').inputValue();
      expect(csrf).not.toBe('');

      /* update-step.php rejects GET and unauthenticated POSTs. */
      const getUpdate = await api.get(urlOf(target, '/install/update-step.php?step=2'));
      expect(getUpdate.status()).toBe(405);

      const postUpdateNoCsrf = await api.post(urlOf(target, '/install/update-step.php'), {
        form: { step: '2' },
      });
      expect(postUpdateNoCsrf.status()).toBe(403);

      /* Client-side progress updates cannot unlock the database/account steps. */
      const postUpdateTooFar = await api.post(urlOf(target, '/install/update-step.php'), {
        form: { step: '3', csrf_token: csrf },
      });
      expect(postUpdateTooFar.status()).toBe(400);
      expect(await postUpdateTooFar.json()).toMatchObject({ success: false });

      /* A valid POST with CSRF may record step 2, but never step 3. */
      const postUpdateStep2 = await api.post(urlOf(target, '/install/update-step.php'), {
        form: { step: '2', csrf_token: csrf },
      });
      expect(postUpdateStep2.status()).toBe(200);
      expect(await postUpdateStep2.json()).toMatchObject({ success: true, step_reached: 2 });

      /* validate-db.php requires POST + CSRF. */
      const getValidate = await api.get(urlOf(target, '/install/validate-db.php'));
      expect(getValidate.status()).toBe(405);

      const validateNoCsrf = await api.post(urlOf(target, '/install/validate-db.php'), {
        form: {
          db_host: DB_HOST,
          db_name: target.database,
          db_port: DB_PORT,
          db_user: DB_USER,
          db_pass: DB_PASS,
        },
      });
      expect(validateNoCsrf.status()).toBe(403);
      expect(await validateNoCsrf.json()).toMatchObject({ success: false });

      /* The main install POST refuses to run before database validation has
         advanced the session to step 3. */
      const earlySubmit = await api.post(urlOf(target, '/install/'), {
        form: {
          csrf_token: csrf,
          db_host: DB_HOST,
          db_name: target.database,
          db_port: DB_PORT,
          db_user: DB_USER,
          db_pass: DB_PASS,
          user_login: ADMIN_USERNAME,
          user_email: ADMIN_EMAIL,
          user_pass1: ADMIN_PASSWORD,
          user_pass2: ADMIN_PASSWORD,
          tbl_prefix: target.tablePrefix,
          site_language: 'en',
          setup: 'install',
        },
      });
      expect(earlySubmit.status()).toBe(403);
    });

    test('installs through the four-step wizard', async ({ page }) => {
      const dialogs: string[] = [];

      page.on('dialog', async (dialog) => {
        dialogs.push(dialog.message());
        await dialog.dismiss();
      });

      await page.goto(urlOf(target, '/install/'));

      /* Fresh session: requirements passed, so the wizard opens on step 2. */
      await expect(page.locator('#step-2')).toBeVisible();
      await page.selectOption('#siteLanguage', 'en');

      await clickButton(page, /Next: Database/);
      await expect(page.locator('#step-3')).toBeVisible();

      await expect(page.locator('#databaseHost')).toHaveAttribute('aria-describedby', 'databaseHostHelp');
      await page.fill('#databaseHost', DB_HOST);
      await page.fill('#databasePort', DB_PORT);
      await page.fill('#databaseName', target.database);
      await page.fill('#databaseUser', DB_USER);
      await page.fill('#tablePrefix', target.tablePrefix);

      /* A wrong password must be rejected by validate-db.php, shown inline
         (non-blocking), and leave the user on step 3. */
      await page.fill('#databasePass', 'definitely-not-the-password');
      const [badValidation] = await Promise.all([
        page.waitForResponse((response) => response.url().includes('/install/validate-db.php')),
        clickButton(page, /Next: Account/),
      ]);
      expect(await badValidation.json()).toMatchObject({ success: false });

      const dbError = page.locator('#dbValidationError');
      await expect(dbError).toBeVisible();
      await expect(dbError).toHaveAttribute('role', 'alert');
      await expect(dbError).toContainText('Database Connection Failed');
      await expect(page.locator('#step-3')).toBeVisible();
      expect(dialogs).toEqual([]);

      /* Correct credentials unlock step 4. */
      await page.fill('#databasePass', DB_PASS);
      const [validation] = await Promise.all([
        page.waitForResponse((response) => response.url().includes('/install/validate-db.php')),
        clickButton(page, /Next: Account/),
      ]);
      expect(await validation.json()).toMatchObject({ success: true });
      await expect(page.locator('#step-4')).toBeVisible();

      await page.fill('[name="user_login"]', ADMIN_USERNAME);
      await page.fill('#email', ADMIN_EMAIL);
      await page.fill('#pass1', ADMIN_PASSWORD);
      await page.fill('#pass2', ADMIN_PASSWORD);

      await Promise.all([
        page.waitForURL(/\/install\/finish\.php/),
        clickButton(page, /Launch My Blog/),
      ]);

      await expect(page.getByText('Installation Successful!')).toBeVisible();
      expect(new URL(page.url()).searchParams.get('status')).toBe('success');

      /* The finish page link is where sub-directory installs used to send
         users to the document root. */
      await expect(page.getByRole('link', { name: /Log In to Dashboard/ })).toHaveAttribute(
        'href',
        urlOf(target, '/admin/login.php'),
      );

      /* Generated environment configuration carries the localhost host + base path. */
      const envPath = path.resolve(process.cwd(), target.appDir, '.env');
      const envContent = fs.readFileSync(envPath, 'utf8');
      expect(envContent).toContain(`APP_URL="${target.origin}${target.basePath}"`);
      expect(envContent).toContain(`DB_PREFIX="${target.tablePrefix}"`);
    });

    test('serves the installed site, admin and API under the same base path', async ({ browser }) => {
      const context = await browser.newContext();
      const request = context.request;

      for (const pagePath of ['/', '/index.php', '/blog', '/admin/login.php']) {
        const response = await request.get(urlOf(target, pagePath));

        expect(response.status(), `${pagePath} status`).toBe(200);
        expect(new URL(response.url()).pathname, `${pagePath} final URL`).toBe(
          expectedPathname(target, pagePath),
        );

        const body = await response.text();
        expect(body, `${pagePath} PHP errors`).not.toContain('<b>Fatal error</b>');
        expect(body, `${pagePath} PHP warnings`).not.toContain('<b>Warning</b>');
      }

      const api = await request.get(urlOf(target, '/api/v1'));

      expect(api.status()).toBe(200);
      expect(api.headers()['content-type']).toContain('application/json');
      expect(await api.json()).toMatchObject({ success: true });

      await context.close();
    });

    test('locks the installer, hides secrets and keeps recovery pages safe', async ({ page }) => {
      const api = page.context().request;

      /* purge_installation() replaces install/index.php with an empty PHP file. */
      const install = await api.get(urlOf(target, '/install/'));
      expect(install.status()).toBe(200);
      expect((await install.text()).trim()).toBe('');

      /* Same paths .htaccess denies on a real web server. */
      const config = await api.get(urlOf(target, '/config.php'));
      expect(config.status()).toBe(403);

      const env = await api.get(urlOf(target, '/.env'));
      expect(env.status()).toBe(403);

      /* setup-db.php recognises all 26 tables (including audit + migrations) and
         points the homepage button at the application base, not /install/. */
      const setupResponse = await page.goto(urlOf(target, '/install/setup-db.php'));
      expect(setupResponse?.status()).toBe(200);
      await expect(page.getByText('System Already Installed')).toBeVisible();
      await expect(page.getByRole('link', { name: /GO TO HOMEPAGE/ })).toHaveAttribute(
        'href',
        urlOf(target, '/'),
      );

      /* An invalid finish token does not reveal success and offers the correct
         login URL instead of a relative redirect that breaks in sub-directories. */
      const finish = await api.get(urlOf(target, '/install/finish.php?status=success&token=invalid'));
      expect(finish.status()).toBe(200);
      const finishBody = await finish.text();
      expect(finishBody).toContain('Installation is already complete.');
      expect(finishBody).toContain(urlOf(target, '/admin/login.php'));
    });

    test('accepts the administrator account created by the wizard', async ({ browser }) => {
      const context = await browser.newContext();
      const page = await context.newPage();

      await page.goto(urlOf(target, '/admin/login.php'));
      await page.fill('#inputLogin', ADMIN_USERNAME);
      await page.fill('#inputPassword', ADMIN_PASSWORD);

      await Promise.all([
        page.waitForURL((url) => url.searchParams.get('load') === 'dashboard'),
        page.locator('input[name="LogIn"]').click(),
      ]);

      await expect(page.getByText('Dashboard').first()).toBeVisible();

      await context.close();
    });
  });
}
