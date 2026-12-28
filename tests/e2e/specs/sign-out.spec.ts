/**
 * After signing out, Back shows no signed-in page, also when another tab signed out, and the browser holds nothing of
 * the account. Needs the app with E2E_HOOKS=true (bash tests/e2e/serve.sh).
 */
import { test, expect } from '@playwright/test';

const baseURL = process.env.E2E_BASE_URL ?? `http://127.0.0.1:${Number(process.env.E2E_PORT ?? 8130)}`;
test.setTimeout(60_000);

for (const where of ['this tab', 'another tab'] as const) {
  test(`Back shows nothing of the account after signing out in ${where}`, async ({ browser }) => {
    const context = await browser.newContext({ baseURL });
    await context.route(url => !url.href.startsWith(baseURL), route => route.abort());
    const me = await (await context.request.post('/_e2e/persona')).json() as { email: string };
    expect((await context.request.post('/_e2e/login', { form: { email: me.email } })).ok()).toBe(true);
    const page = await context.newPage();
    await page.goto('/links');
    await expect(page.locator('main')).toBeVisible();
    await page.waitForLoadState('networkidle');
    expect(await page.evaluate(async () => [
      ...Object.keys(localStorage).filter(k => !/theme|cookie_consent/.test(k)), ...Object.keys(sessionStorage),
      ...(await indexedDB.databases()).map(d => d.name), ...await caches.keys(),
    ])).toEqual([]);

    const leave = `/auth/sso/logout?next=${encodeURIComponent(`${baseURL}/about`)}`;
    if (where === 'another tab') {
      await page.goto('/about');
      await (await context.newPage()).goto(leave);
    } else {
      await page.goto(leave);
    }
    // the protected page is asked again, and the server sends the visitor to the sign-in
    const asked = page.waitForRequest(r => r.isNavigationRequest() && new URL(r.url()).pathname === '/links');
    await page.evaluate(() => { setTimeout(() => history.back(), 0); });
    expect((await (await asked).response())?.status()).toBe(302);
    await context.close();
  });
}
