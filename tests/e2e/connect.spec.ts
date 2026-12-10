import { test, expect } from '@playwright/test';

// Integration step 3 – connecting a Distill account (US-29, contract section 2).
//
// Distill is never called. Playwright does not intercept requests that follow a redirect,
// so the test catches OndeVai's own POST /connect/distill instead: it reads the redirect
// address (Location) without following it, and shows a small fake page. Any direct request
// to Distill's address is blocked as well, as a safety net.

const DISTILL = 'https://distill-ma7f.vercel.app';
const CALLBACK = `${DISTILL}/connect/ondevai/callback`;

test('log in from the connect page, confirm, and go back to Distill with a code and the same state', async ({ page }) => {
  await page.route(`${DISTILL}/**`, (route) => route.abort());

  let location = '';
  await page.route('**/connect/distill', async (route) => {
    if (route.request().method() !== 'POST') {
      return route.continue();
    }
    const response = await route.fetch({ maxRedirects: 0 }); // OndeVai's answer, redirect not followed
    location = response.headers()['location'] ?? '';
    return route.fulfill({ status: 200, contentType: 'text/html', body: '<h1>Fake Distill callback</h1>' });
  });

  const state = `e2e-${Date.now()}+a/b=c`; // with characters that must be URL-encoded

  // Not logged in: the connect page sends us to log in first …
  await page.goto(`/connect/distill?state=${encodeURIComponent(state)}&returnUrl=${encodeURIComponent(CALLBACK)}`);
  await expect(page).toHaveURL(/\/login$/);
  await page.getByLabel('Email').fill('pedro@example.com');
  await page.getByLabel('Password').fill('ondevai');
  await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();

  // … and then brings us back to the same connect page
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Connect your Distill account?');
  await expect(page.getByRole('main').getByText('pedro@example.com')).toBeVisible();

  await page.getByRole('button', { name: 'Confirm' }).click();
  await expect(page.getByRole('heading', { name: 'Fake Distill callback' })).toBeVisible();

  const url = new URL(location);
  expect(url.origin + url.pathname).toBe(CALLBACK);
  expect(url.searchParams.get('state')).toBe(state);
  expect(url.searchParams.get('code')).toMatch(/^[A-Za-z0-9]{16}$/);
});
