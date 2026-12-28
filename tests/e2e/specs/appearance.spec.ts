/**
 * Things only a browser can measure: the keyboard focus can be seen on every control, no page scrolls sideways, and a
 * ticked box looks ticked. Needs the app with E2E_HOOKS=true (bash tests/e2e/serve.sh).
 */
import { test, expect, type Browser } from '@playwright/test';

const baseURL = process.env.E2E_BASE_URL ?? `http://127.0.0.1:${Number(process.env.E2E_PORT ?? 8130)}`;
test.setTimeout(120_000);
let ipCounter = 0;
const fakeIp = () => { const n = (process.pid * 7919 + ++ipCounter * 13) % 65534 + 1; return `198.18.${n >> 8}.${n & 255}`; };

async function open(browser: Browser, o: { theme?: 'light' | 'dark'; member?: boolean; lang?: string; width?: number; forced?: boolean } = {}) {
  const ip = fakeIp();
  const context = await browser.newContext({ baseURL, viewport: { width: o.width ?? 1280, height: 900 }, extraHTTPHeaders: { 'X-Forwarded-For': ip }, forcedColors: o.forced ? 'active' : 'none', reducedMotion: 'reduce' });
  await context.route(url => !url.href.startsWith(baseURL), route => route.abort());
  await context.addInitScript(() => { try { localStorage.setItem('cookie_consent', 'accepted'); } catch { /* private window */ } });
  await context.addCookies([{ name: 'hop_lang', value: o.lang ?? 'en', url: baseURL }, { name: 'hop_theme', value: o.theme ?? 'light', url: baseURL }]);
  if (o.member) {
    const res = await fetch(`${baseURL}/_e2e/persona`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Forwarded-For': ip }, body: '{}' });
    const me = await res.json() as { email: string };
    expect((await context.request.post('/_e2e/login', { form: { email: me.email } })).ok()).toBe(true);
  }
  return { page: await context.newPage(), context };
}

/** The element with the focus: the contrast of its outline with the surface it is drawn on. */
const outline = () => {
  const el = document.activeElement as HTMLElement | null;
  if (!el || el === document.body || !el.getBoundingClientRect().width) return null;
  const context = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true })!;
  const rgba = (colour: string) => { context.clearRect(0, 0, 1, 1); context.fillStyle = colour; context.fillRect(0, 0, 1, 1); return Array.from(context.getImageData(0, 0, 1, 1).data); };
  const style = getComputedStyle(el);
  let below = document.documentElement.classList.contains('dark') ? [8, 11, 24] : [255, 255, 255];
  const layers: number[][] = [];
  for (let e: HTMLElement | null = parseFloat(style.outlineOffset) < 0 ? el : el.parentElement; e; e = e.parentElement) layers.push(rgba(getComputedStyle(e).backgroundColor));
  for (const [r, g, b, a] of layers.reverse()) below = [r, g, b].map((v, i) => v * a / 255 + below[i] * (1 - a / 255));
  const light = (c: number[]) => c.slice(0, 3).map(v => v / 255).map(v => v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);
  const [a, b] = [light(rgba(style.outlineColor)), light(below)];
  return { what: `${el.tagName}.${el.className}`.slice(0, 90), drawn: style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) >= 2, contrast: (Math.max(a, b) + .05) / (Math.min(a, b) + .05) };
};

for (const theme of ['light', 'dark'] as const) {
  test(`${theme}: every control shows the keyboard focus`, async ({ browser }) => {
    for (const [path, member] of [['/', false], ['/qr', false], ['/dashboard', true], ['/links', true], ['/settings', true]] as const) {
      const { page, context } = await open(browser, { theme, member });
      await page.goto(path);
      let seen = 0;
      for (let i = 0; i < 45; i++) {
        await page.keyboard.press('Tab');
        const focus = await page.evaluate(outline);
        if (!focus) continue;
        seen++;
        expect(focus.drawn, `${path} ${focus.what}`).toBe(true);
        expect(focus.contrast, `${path} ${focus.what}`).toBeGreaterThanOrEqual(3);
      }
      expect(seen, path).toBeGreaterThan(10);
      await context.close();
    }
  });
}

test('forced colours keep the focus outline', async ({ browser }) => {
  const { page, context } = await open(browser, { member: true, forced: true });
  await page.goto('/dashboard');
  for (let i = 0; i < 12; i++) {
    await page.keyboard.press('Tab');
    const focus = await page.evaluate(outline);
    if (focus) expect(focus.drawn, focus.what).toBe(true);
  }
  await context.close();
});

test('long German and Russian button texts wrap instead of pushing the page sideways', async ({ browser }) => {
  for (const [lang, path] of [['de', '/api-docs'], ['fr', '/api-docs'], ['ru', '/qr-codes'], ['de', '/links'], ['de', '/changelog']]) {
    const { page, context } = await open(browser, { lang, member: true });
    await page.goto(path);
    for (const width of [320, 360, 640, 700, 1024, 1100, 1280]) {
      await page.setViewportSize({ width, height: 900 });
      expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), `${path} ${lang} ${width}`).toBeLessThanOrEqual(0);
    }
    await context.close();
  }
});

test('a ticked box is filled, an empty one has an edge that can be seen', async ({ browser }) => {
  const { page, context } = await open(browser, { member: true });
  await page.goto('/links');
  const slug = `tick-${Date.now().toString(36)}`;
  const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
  expect((await context.request.post('/links', { headers: { 'X-CSRF-TOKEN': token!, Accept: 'application/json' }, data: { target_url: 'https://example.com/a', slug, status: 'active' } })).ok()).toBe(true);
  await page.goto('/links');
  const tick = page.locator('input[type="checkbox"]:visible').last();
  const look = () => tick.evaluate(el => ({ fill: getComputedStyle(el).backgroundColor, edge: getComputedStyle(el).borderColor }));
  const empty = await look();
  await tick.check();
  expect((await look()).fill).not.toBe(empty.fill);
  expect((await look()).fill).not.toMatch(/, 0\)|transparent/);
  expect(empty.edge).not.toMatch(/\/ 0\.|, 0\.\d+\)/);
  await context.close();
});

test('the closed phone menu takes no Tab stop; opened it has the focus and gives it back', async ({ browser }) => {
  const { page, context } = await open(browser, { member: true, width: 390 });
  await page.goto('/dashboard');
  const opener = page.getByRole('button', { name: 'Open menu' });
  for (let i = 0; i < 25; i++) {
    await page.keyboard.press('Tab');
    expect(await page.evaluate(() => document.activeElement!.getBoundingClientRect().right), 'focus outside the screen').toBeGreaterThanOrEqual(0);
  }
  await opener.click();
  await expect(page.getByRole('button', { name: 'Close menu' })).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(opener).toBeFocused();
  await context.close();
});

test('on a phone the menu is closed from the first paint, before any script has run', async ({ browser }) => {
  const { page, context } = await open(browser, { member: true, width: 390 });
  await context.route(/\/build\/assets\/app-.*\.js/, route => route.abort());
  await page.goto('/dashboard');
  await expect(page.locator('aside')).toBeHidden();
  await page.setViewportSize({ width: 1280, height: 800 });   // on a wide screen it is always there
  await expect(page.locator('aside')).toBeInViewport();
  await context.close();
});
