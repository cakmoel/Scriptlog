import { expect, test, type Page } from '@playwright/test';

/**
 * Browser installation wizard, exercised twice: once at the document root and
 * once in a sub-directory (http://127.0.0.1:8098/weblog/).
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
   a mixed-case, digit and symbol password. */
const ADMIN_USERNAME = 'administrator';
const ADMIN_PASSWORD = 'Installer#2026';
const ADMIN_EMAIL = 'installer@example.com';

interface InstallTarget {
  /** Human readable target name used in test titles. */
  readonly name: string;
  /** Scheme, host and port, e.g. http://127.0.0.1:8098 */
  readonly origin: string;
  /** Application base path relative to the document root ('' or '/weblog'). */
  readonly basePath: string;
  /** Database prepared by e2e/installer/prepare.mjs for this target. */
  readonly database: string;
  /** Table prefix typed into step 3. */
  readonly tablePrefix: string;
}

const TARGETS: readonly InstallTarget[] = [
  {
    name: 'root install',
    origin: 'http://127.0.0.1:8097',
    basePath: '',
    database: 'blogware_e2e_install_root',
    tablePrefix: 'rootinstall_',
  },
  {
    name: 'sub-directory install',
    origin: 'http://127.0.0.1:8098',
    basePath: '/weblog',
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
 * Click a wizard step button without Playwright's actionability checks.
 *
 * Every goToStep() ends with window.scrollTo({behavior:'smooth'}), which keeps
 * the below-the-fold step buttons moving and makes a real mouse click time out
 * waiting for stability in headless Chromium. Dispatching the click still runs
 * the button's real onclick handler (and the form's native submit behaviour),
 * so the wizard's client and server state machines stay fully covered.
 */
function clickWizardButton(page: Page, name: RegExp): Promise<void> {
  return page.getByRole('button', { name }).dispatchEvent('click');
}

for (const target of TARGETS) {
  test.describe.serial(`${target.name} (${target.basePath || '/'})`, () => {
    test.use({ baseURL: target.origin + target.basePath });

    test('sends an uninstalled site to the wizard inside its base path', async ({ page }) => {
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
      // Retry-aware redirect assertion: the server answers with a 302 into the
      // wizard, and the final URL must settle on <base>/install/ before the
      // base-path contract below is checked. A one-shot pathname read raced the
      // redirect on slow CI runners and failed first attempts spuriously.
      await expect(page).toHaveURL(`${target.origin}${target.basePath}/install/`);
      expect(new URL(page.url()).pathname).toBe(`${target.basePath}/install/`);

      /* The wizard must post back to itself, not to the document root. */
      await expect(page.locator('#installForm')).toHaveAttribute(
        'action',
        urlOf(target, '/install/'),
      );

      /* With a fresh session the wizard records step 1 as reached and opens on
         step 2 ("Preferences"). Landing on step 2 therefore proves both that
         the base path is right and that are_all_requirements_met() passed -
         otherwise the server pins the wizard back to the step 1 dashboard and
         the "Requirements Not Met" button. */
      await expect(page.locator('#step-2')).toBeVisible();
      await expect(page.locator('#step-1')).toBeHidden();
      await expect(page.locator('#step-4')).toBeHidden();

      /* Catches base-path regressions in the installer's CSS/JS/image URLs. */
      expect(failedResources).toEqual([]);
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

      /* Step 2 -> 3 records progress server-side (update-step.php); the POST
         handler refuses to continue unless the session reached step 3. */
      await Promise.all([
        page.waitForResponse(
          (response) =>
            response.url().includes('/install/update-step.php')
            && new URL(response.url()).searchParams.get('step') === '3'
            && response.status() === 200,
        ),
        clickWizardButton(page, /Next: Database/),
      ]);
      await expect(page.locator('#step-3')).toBeVisible();

      await page.fill('#databaseHost', DB_HOST);
      await page.fill('#databasePort', DB_PORT);
      await page.fill('#databaseName', target.database);
      await page.fill('#databaseUser', DB_USER);
      await page.fill('#tablePrefix', target.tablePrefix);

      /* A wrong password must be rejected by validate-db.php and leave the
         user on step 3. */
      await page.fill('#databasePass', 'definitely-not-the-password');
      await clickWizardButton(page, /Next: Account/);
      await expect.poll(() => dialogs.length).toBe(1);
      expect(dialogs[0]).toContain('Database Connection Failed');
      await expect(page.locator('#step-3')).toBeVisible();

      /* Correct credentials unlock step 4. */
      await page.fill('#databasePass', DB_PASS);
      const [validation] = await Promise.all([
        page.waitForResponse((response) => response.url().includes('/install/validate-db.php')),
        clickWizardButton(page, /Next: Account/),
      ]);
      expect(await validation.json()).toMatchObject({ success: true });
      await expect(page.locator('#step-4')).toBeVisible();

      await page.fill('[name="user_login"]', ADMIN_USERNAME);
      await page.fill('#email', ADMIN_EMAIL);
      await page.fill('#pass1', ADMIN_PASSWORD);
      await page.fill('#pass2', ADMIN_PASSWORD);

      await Promise.all([
        page.waitForURL(/\/install\/finish\.php/),
        clickWizardButton(page, /Launch My Blog/),
      ]);

      await expect(page.getByText('Installation Successful!')).toBeVisible();
      expect(new URL(page.url()).searchParams.get('status')).toBe('success');

      /* The finish page link is where sub-directory installs used to send
         users to the document root. */
      await expect(page.getByRole('link', { name: /Log In to Dashboard/ })).toHaveAttribute(
        'href',
        urlOf(target, '/admin/login.php'),
      );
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

    test('locks the installer and hides secrets after a successful install', async ({ request }) => {
      /* purge_installation() replaces install/index.php with an empty PHP file. */
      const install = await request.get(urlOf(target, '/install/'));
      expect(install.status()).toBe(200);
      expect((await install.text()).trim()).toBe('');

      /* Same paths .htaccess denies on a real web server. */
      const config = await request.get(urlOf(target, '/config.php'));
      expect(config.status()).toBe(403);

      const env = await request.get(urlOf(target, '/.env'));
      expect(env.status()).toBe(403);
    });

    test('accepts the administrator account created by the wizard', async ({ browser }) => {
      const context = await browser.newContext();
      const page = await context.newPage();

      await page.goto(urlOf(target, '/admin/login.php'));
      await page.fill('#inputLogin', ADMIN_USERNAME);
      await page.fill('#inputPassword', ADMIN_PASSWORD);

      await Promise.all([
        page.waitForURL((url) => url.searchParams.get('load') === 'dashboard'),
        page.locator('input[name="LogIn"]').dispatchEvent('click'),
      ]);

      await expect(page.getByText('Dashboard').first()).toBeVisible();

      await context.close();
    });
  });
}
