// theme-activation-csp.spec.ts
//
// Browser regression coverage for the admin appearance controls after the
// CSP-safe rewrite. These tests click the real buttons (not the activation
// URLs) so a return to javascript: links fails under the enforced
// nonce-based Content-Security-Policy.

import { test, expect, type Locator, type Page } from '@playwright/test';
import {
  BASE_URL,
  adminLogin,
  clearLoginAttempts,
  dbRows,
  dbScalar,
  runSql,
} from './gdpr-fixtures';
import { isReportOnlyCspNoise } from './prismjs-fixtures';

/** Fake license key; the upstream mock always rejects it. */
const FAKE_LICENSE_KEY = 'E2EFAKEKEY123';

/** Marker used in snapshots to distinguish SQL NULL from the string "NULL". */
const NULL_MARKER = '__E2E_SQL_NULL__';

/** Snapshot of every tbl_themes column these actions can mutate. */
let themeSnapshot: Array<Record<string, string>> = [];

/** Snapshot of tbl_theme_licenses so a valid-key test elsewhere is preserved. */
let licenseSnapshot: Array<Record<string, string>> = [];

/** IDs/titles resolved from the e2e database (IDs are not stable). */
let blogThemeId = '';
let freeThemeId = '';
let freeThemeTitle = '';
let premiumThemeId = '';
let premiumThemeTitle = '';

/**
 * Snapshot expression for a nullable text column. HEX() keeps tabs/newlines
 * intact through the mysql CLI tab-delimited output; the marker preserves NULL.
 *
 * @param column Column name.
 * @returns SELECT expression aliased back to the column name.
 */
function nullableTextSnapshot(column: string): string {
  return `IF(${column} IS NULL, '${NULL_MARKER}', HEX(${column})) AS ${column}`;
}

/**
 * SQL literal for a snapshotted value.
 *
 * @param value Raw value from dbRows().
 * @param isHex Whether the value came from HEX().
 * @returns SQL literal.
 */
function sqlLiteral(value: string | undefined, isHex = false): string {
  if (value === undefined || value === NULL_MARKER) {
    return 'NULL';
  }
  if (isHex) {
    return `UNHEX('${value.replace(/[^A-F0-9]/gi, '')}')`;
  }
  return `'${value.replace(/\\/g, '\\\\').replace(/'/g, "''")}'`;
}

/**
 * Theme status by numeric ID.
 *
 * @param id Theme ID.
 * @returns theme_status value.
 */
function themeStatusById(id: string): string {
  return dbScalar(
    `SELECT theme_status FROM tbl_themes WHERE ID = ${Number(id)}`,
  );
}

/**
 * Arrange a deterministic active-theme baseline without the browser.
 *
 * @param activeId Theme ID to mark active; all others become inactive.
 * @returns void
 */
function activateOnly(activeId: string): void {
  runSql(
    `UPDATE tbl_themes SET theme_status = CASE WHEN ID = ${Number(activeId)} THEN 'Y' ELSE 'N' END`,
  );
}

/**
 * Restore the exact theme/license state captured before the suite.
 *
 * @returns void
 */
function restoreThemeState(): void {
  const statements: string[] = ['START TRANSACTION'];

  for (const row of themeSnapshot) {
    statements.push(
      `UPDATE tbl_themes SET theme_status = ${sqlLiteral(row.theme_status, true)}, `
        + `theme_type = ${sqlLiteral(row.theme_type, true)}, `
        + `license_key = ${sqlLiteral(row.license_key, true)}, `
        + `license_status = ${sqlLiteral(row.license_status, true)}, `
        + `license_expires_at = ${sqlLiteral(row.license_expires_at, true)} `
        + `WHERE ID = ${Number(row.ID)}`,
    );
  }

  statements.push('DELETE FROM tbl_theme_licenses');

  for (const row of licenseSnapshot) {
    statements.push(
      'INSERT INTO tbl_theme_licenses '
        + '(ID, theme_id, license_key, license_status, domain, remote_license_id, activated_at, expires_at) '
        + 'VALUES ('
        + [
          sqlLiteral(row.ID),
          sqlLiteral(row.theme_id),
          sqlLiteral(row.license_key, true),
          sqlLiteral(row.license_status, true),
          sqlLiteral(row.domain, true),
          sqlLiteral(row.remote_license_id),
          sqlLiteral(row.activated_at),
          sqlLiteral(row.expires_at),
        ].join(', ')
        + ')',
    );
  }

  statements.push('COMMIT');
  runSql(statements.join(';\n'));
}

/**
 * Install CSP violation capture, open the theme list, and assert the enforced
 * policy is nonce-based. Must be called after adminLogin().
 *
 * @param page Playwright page.
 * @returns Console CSP violations collected for this page.
 */
async function openTemplatesUnderCsp(page: Page): Promise<string[]> {
  const consoleViolations: string[] = [];

  page.on('console', (msg): void => {
    const text: string = msg.text();
    if (
      /content security policy|refused to (load|execute|apply)/i.test(text) &&
      !isReportOnlyCspNoise(text)
    ) {
      consoleViolations.push(text);
    }
  });

  await page.addInitScript((): void => {
    type CspWindow = Window & { __themeActionCsp?: string[] };
    const cspWindow = window as CspWindow;
    cspWindow.__themeActionCsp = cspWindow.__themeActionCsp ?? [];
    document.addEventListener('securitypolicyviolation', (event): void => {
      const violation = event as SecurityPolicyViolationEvent;
      cspWindow.__themeActionCsp?.push(
        `${violation.disposition} ${violation.violatedDirective} ${violation.blockedURI}`,
      );
    });
  });

  const response = await page.goto(
    `${BASE_URL}/admin/index.php?load=templates`,
    { waitUntil: 'domcontentloaded' },
  );
  expect(response?.status()).toBe(200);

  const csp: string = response?.headers()['content-security-policy'] ?? '';
  expect(csp, 'enforced CSP header present').toContain("script-src 'self'");
  expect(csp, 'script attributes blocked').toContain("script-src-attr 'none'");
  const directives: string[] = csp
    .split(';')
    .map((directive: string): string => directive.trim());
  const scriptSrc: string =
    directives.find((directive: string): boolean => directive.startsWith('script-src ')) ?? '';
  expect(scriptSrc, 'script-src is nonce-only').not.toContain("'unsafe-inline'");
  const scriptSrcElem: string | undefined = directives.find(
    (directive: string): boolean => directive.startsWith('script-src-elem '),
  );
  if (scriptSrcElem !== undefined) {
    expect(scriptSrcElem, 'script-src-elem is nonce-only').not.toContain("'unsafe-inline'");
  }

  const nonceMatch: RegExpMatchArray | null = csp.match(/'nonce-([^']+)'/);
  expect(nonceMatch, 'per-request script nonce present').not.toBeNull();
  const expectedNonce: string = nonceMatch?.[1] ?? '';

  // Browsers hide nonce attribute values from DOM APIs after parsing, so check
  // the raw response body instead of getAttribute('nonce').
  const html: string = (await response?.text()) ?? '';
  const themeActionScript: RegExpMatchArray | null = html.match(
    /<script[^>]*>[\s\S]*?data-theme-action[\s\S]*?<\/script>/,
  );
  expect(themeActionScript, 'theme action script found in response').not.toBeNull();
  expect(
    themeActionScript?.[0],
    'theme action listeners are in a script carrying the CSP nonce',
  ).toContain(`nonce="${expectedNonce}"`);

  return consoleViolations;
}

/**
 * Read CSP violation events recorded on the current document. The init script
 * resets this array on every navigation, so callers must capture it before the
 * click that navigates away.
 *
 * @param page Playwright page.
 * @returns Violation events recorded on the current document.
 */
async function readDomCspViolations(page: Page): Promise<string[]> {
  return page.evaluate(
    (): string[] =>
      (window as unknown as { __themeActionCsp?: string[] }).__themeActionCsp ?? [],
  );
}

/**
 * Click a theme action and accept its native dialog, even when an assertion
 * about the dialog fails (otherwise Playwright teardown blocks on the dialog).
 *
 * @param page Playwright page.
 * @param button Button locator to click.
 * @param expectedType Expected dialog type.
 * @param expectedMessage Fragment expected in the dialog message.
 * @param promptValue Value to accept for prompt dialogs.
 * @returns void
 */
async function clickAndAcceptDialog(
  page: Page,
  button: Locator,
  expectedType: 'confirm' | 'prompt',
  expectedMessage: string,
  promptValue = '',
): Promise<void> {
  // Register an async handler before clicking: click() waits for the dialog to
  // be handled, so awaiting waitForEvent('dialog') after click() deadlocks.
  let dialogAssertionError: unknown = null;
  const dialogHandled = new Promise<void>((resolve): void => {
    page.once('dialog', async (dialog): Promise<void> => {
      try {
        expect(dialog.type()).toBe(expectedType);
        expect(dialog.message()).toContain(expectedMessage);
      } catch (error) {
        dialogAssertionError = error;
      } finally {
        if (dialog.type() === 'prompt') {
          await dialog.accept(promptValue);
        } else {
          await dialog.accept();
        }
        resolve();
      }
    });
  });

  await button.click();
  await dialogHandled;
  if (dialogAssertionError !== null) {
    throw dialogAssertionError;
  }
}

/**
 * Assert that no enforced CSP violation was reported on either side of the
 * action navigation.
 *
 * @param page Playwright page.
 * @param beforeClickViolations Violations captured before the click.
 * @param consoleViolations Console violations collected for the page.
 * @returns void
 */
async function expectNoEnforcedCspViolations(
  page: Page,
  beforeClickViolations: string[],
  consoleViolations: string[],
): Promise<void> {
  const afterClickViolations: string[] = await readDomCspViolations(page);
  const enforced: string[] = beforeClickViolations
    .concat(afterClickViolations)
    .filter((violation: string): boolean => violation.startsWith('enforce'));
  expect(enforced, 'no enforced CSP violation events').toEqual([]);
  expect(consoleViolations, 'no CSP console violations').toEqual([]);
}

// NOTE: adminLogin does not complete in webkit in this dev env (pre-existing,
// affects all admin e2e specs), so this spec skips the webkit project.
test.describe.serial('theme admin actions under enforced CSP', () => {
  test.beforeEach(({ browserName }): void => {
    test.skip(
      browserName === 'webkit',
      'adminLogin does not complete in webkit in this dev env (pre-existing, affects all admin e2e specs)',
    );
  });

  test.beforeAll((): void => {
    themeSnapshot = dbRows(
      'SELECT ID, '
        + 'HEX(theme_status) AS theme_status, '
        + 'HEX(theme_type) AS theme_type, '
        + `${nullableTextSnapshot('license_key')}, `
        + `${nullableTextSnapshot('license_status')}, `
        + `${nullableTextSnapshot('license_expires_at')} `
        + 'FROM tbl_themes ORDER BY ID',
    );
    licenseSnapshot = dbRows(
      'SELECT ID, theme_id, '
        + `${nullableTextSnapshot('license_key')}, `
        + `${nullableTextSnapshot('license_status')}, `
        + `${nullableTextSnapshot('domain')}, `
        + `IF(remote_license_id IS NULL, '${NULL_MARKER}', remote_license_id) AS remote_license_id, `
        + `IF(activated_at IS NULL, '${NULL_MARKER}', activated_at) AS activated_at, `
        + `IF(expires_at IS NULL, '${NULL_MARKER}', expires_at) AS expires_at `
        + 'FROM tbl_theme_licenses ORDER BY ID',
    );
    clearLoginAttempts();

    blogThemeId = dbScalar(
      "SELECT ID FROM tbl_themes WHERE theme_directory = 'blog' ORDER BY ID LIMIT 1",
    );
    freeThemeId = dbScalar(
      "SELECT ID FROM tbl_themes WHERE theme_directory = 'tastybites' ORDER BY ID LIMIT 1",
    );
    freeThemeTitle = dbScalar(
      "SELECT theme_title FROM tbl_themes WHERE theme_directory = 'tastybites' ORDER BY ID LIMIT 1",
    );
    premiumThemeId = dbScalar(
      "SELECT ID FROM tbl_themes WHERE theme_directory = 'restoblog' ORDER BY ID LIMIT 1",
    );
    premiumThemeTitle = dbScalar(
      "SELECT theme_title FROM tbl_themes WHERE theme_directory = 'restoblog' ORDER BY ID LIMIT 1",
    );
  });

  test.afterEach((): void => {
    restoreThemeState();
  });

  test.afterAll((): void => {
    restoreThemeState();
    clearLoginAttempts();
  });

  test('free activation button works under the enforced CSP', async ({ page }) => {
    test.skip(!freeThemeId || !blogThemeId, 'free/blog theme rows not installed');

    activateOnly(blogThemeId);
    await adminLogin(page);
    const consoleViolations = await openTemplatesUnderCsp(page);
    const beforeClickViolations = await readDomCspViolations(page);
    expect(themeStatusById(freeThemeId)).toBe('N');

    await clickAndAcceptDialog(
      page,
      page.locator(`button[data-theme-action="activate"][data-theme-id="${freeThemeId}"]`),
      'confirm',
      freeThemeTitle,
    );

    await page.waitForURL(/[?&]status=themeActivated/);
    expect(themeStatusById(freeThemeId)).toBe('Y');
    expect(themeStatusById(blogThemeId)).toBe('N');
    await expectNoEnforcedCspViolations(page, beforeClickViolations, consoleViolations);
  });

  test('premium activation button opens the license prompt and fails closed', async ({
    page,
  }) => {
    test.skip(!premiumThemeId || !blogThemeId, 'premium/blog theme rows not installed');

    activateOnly(blogThemeId);
    await adminLogin(page);
    const consoleViolations = await openTemplatesUnderCsp(page);
    const beforeClickViolations = await readDomCspViolations(page);
    const beforeStatus = themeStatusById(premiumThemeId);
    expect(beforeStatus).toBe('N');

    await clickAndAcceptDialog(
      page,
      page.locator(`button[data-theme-action="activate-premium"][data-theme-id="${premiumThemeId}"]`),
      'prompt',
      premiumThemeTitle,
      FAKE_LICENSE_KEY,
    );

    await page.waitForURL(/[?&]error=themeLicenseError/);
    const flashText: string = (
      await page.locator('.alert, .callout').allInnerTexts()
    ).join('\n');
    expect(flashText).toContain('License Error');
    expect(themeStatusById(premiumThemeId)).toBe(beforeStatus);
    await expectNoEnforcedCspViolations(page, beforeClickViolations, consoleViolations);
  });

  test('deactivation button works under the enforced CSP', async ({ page }) => {
    test.skip(!freeThemeId || !blogThemeId, 'free/blog theme rows not installed');

    // Put the free theme in the activatable state without clicking the button;
    // the deactivation button itself is what this test exercises.
    activateOnly(freeThemeId);
    expect(themeStatusById(freeThemeId)).toBe('Y');

    await adminLogin(page);
    const consoleViolations = await openTemplatesUnderCsp(page);
    const beforeClickViolations = await readDomCspViolations(page);

    await clickAndAcceptDialog(
      page,
      page.locator(`button[data-theme-action="deactivate"][data-theme-id="${freeThemeId}"]`),
      'confirm',
      freeThemeTitle,
    );

    await page.waitForURL(/[?&]status=themeDeactivated/);
    expect(themeStatusById(freeThemeId)).toBe('N');
    expect(themeStatusById(blogThemeId)).toBe('Y');
    await expectNoEnforcedCspViolations(page, beforeClickViolations, consoleViolations);
  });
});
