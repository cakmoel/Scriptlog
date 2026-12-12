import { expect, test } from '@playwright/test';

/**
 * Regression: when config.php/.env point at an existing but EMPTY/mismatched
 * database schema, the front controller must fail closed with a self-contained
 * 503 page. It must NOT redirect-loop (the original bug) and must NOT leak
 * credentials/DSN/host paths.
 *
 * The fixture (prepare.mjs) copies the app to a throw-away dir and writes a
 * config pointing at an empty DB with a non-matching prefix.
 */
test.describe('dispatcher misconfiguration (empty DB / prefix mismatch)', () => {
  test('GET / returns 503 HTML (no redirect loop) with actionable guidance', async ({ request }) => {
    const response = await request.get('/', { maxRedirects: 0 });

    expect(response.status()).toBe(503);
    expect(response.headers()['content-type']).toContain('text/html');
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['retry-after']).toBe('300');

    // A redirect loop would return 301/302 to /index.php. Assert none.
    expect(response.headers()['location']).toBeUndefined();

    const body = await response.text();
    expect(body).toContain('<!doctype html>');
    expect(body).toContain('lang="en"');
    expect(body).toContain('503 Service Unavailable');
    expect(body).toContain('Service temporarily unavailable');
    expect(body).toContain('request dispatcher was not initialized');
    expect(body).toContain('config.php');
    expect(body).toContain('.env');
    expect(body).toContain('table prefix');
    expect(body).toContain('tbl_settings');
    expect(body).toContain('tbl_themes');
    expect(body).toContain('tbl_users');
    expect(body).toContain('name="robots" content="noindex,nofollow"');

    // Must not leak secrets / environment specifics.
    expect(body.toLowerCase()).not.toContain('password');
    expect(body).not.toContain('DB_PASS');
    expect(body).not.toContain('blogware_e2e_dispatcher_misconfig');
    expect(body).not.toContain('mis_');
    expect(body).not.toContain('/var/www');
    expect(body).not.toContain('userblogware');
    expect(body).not.toContain('127.0.0.1');
  });

  test('GET /index.php returns the same 503 (no redirect loop)', async ({ request }) => {
    const response = await request.get('/index.php', { maxRedirects: 0 });

    expect(response.status()).toBe(503);
    expect(response.headers()['location']).toBeUndefined();

    const body = await response.text();
    expect(body).toContain('503 Service Unavailable');
    expect(body).toContain('service-unavailable-title');
  });

  test('unknown path still short-circuits to 404 (no redirect loop)', async ({ request }) => {
    const response = await request.get('/some-missing-page', { maxRedirects: 0 });

    // lib/main.php validates known URL patterns before bootstrap, so an
    // unknown path is a plain 404 regardless of the broken database.
    expect(response.status()).toBe(404);
    expect(response.headers()['location']).toBeUndefined();
  });

  test('valid front route (query string) reaches bootstrap and returns 503', async ({ request }) => {
    const response = await request.get('/?p=1', { maxRedirects: 0 });

    expect(response.status()).toBe(503);
    expect(response.headers()['location']).toBeUndefined();

    const body = await response.text();
    expect(body).toContain('Service temporarily unavailable');
    expect(body).toContain('service-unavailable-title');
  });

  test('503 page is accessible and renders as a usable document', async ({ page }) => {
    const response = await page.goto('/', { waitUntil: 'domcontentloaded' });

    expect(response).not.toBeNull();
    expect(response?.status()).toBe(503);

    // No redirect loop: browser ends on the same origin root.
    expect(new URL(page.url()).pathname).toBe('/');

    await expect(page.locator('main[role="main"]')).toHaveCount(1);
    await expect(page.locator('#service-unavailable-title')).toHaveText('Service temporarily unavailable');
    await expect(page.locator('h1')).toHaveCount(1);
    await expect(page.getByText('503 Service Unavailable', { exact: true })).toBeVisible();
    await expect(page.getByText('What to check', { exact: true })).toBeVisible();

    // Actionable steps are visible.
    const items = page.locator('main li');
    await expect(items).toHaveCount(4);
    await expect(items.nth(0)).toContainText('config.php');
    await expect(items.nth(0)).toContainText('.env');
    await expect(items.nth(1)).toContainText('tbl_settings');

    // Basic responsive/layout sanity: content is within viewport width (no horizontal overflow).
    const hasHorizontalOverflow = await page.evaluate(() => {
      const el = document.documentElement;
      return el.scrollWidth > el.clientWidth + 2;
    });
    expect(hasHorizontalOverflow).toBe(false);

    // Landmark/heading discoverable by role.
    await expect(page.getByRole('main')).toBeVisible();
    await expect(page.getByRole('heading', { level: 1, name: 'Service temporarily unavailable' })).toBeVisible();
  });
});
