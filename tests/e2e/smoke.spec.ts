import { test, expect } from '@playwright/test';

// Smoke test: is the deployed site alive and are the main pages working?
// READ-ONLY: it only opens pages and logs in (a session, nothing is written to the database),
// so it is safe to run against the live site. Needs the demo data (seed user Inês).
//
// Live:   BASE_URL=https://<your-service>.onrender.com npx playwright test --config playwright.smoke.config.ts
// Locally it also runs as part of the normal `npx playwright test` (against the local test server).

test('smoke: landing, log in, Bring along, Rewards', async ({ page }) => {
  // The free Render service sleeps after 15 minutes without visitors; waking up takes about a minute
  test.setTimeout(180_000);

  await page.goto('/', { timeout: 120_000 });
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Neighbours shopping for neighbours.');

  await page.goto('/login');
  await page.getByLabel('Email').fill('ines@example.com');
  await page.getByLabel('Password').fill('ondevai');
  await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();
  await expect(page).toHaveURL(/\/dashboard$/);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Hello, Inês');

  await page.goto('/bring-along');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Lists to bring along');
  await expect(page.getByLabel('I am going to')).toBeVisible();
  await expect(page.getByRole('navigation', { name: 'Which requests' })).toBeVisible();

  await page.goto('/rewards');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Rewards');
  await expect(page.locator('.balance__points')).toContainText('points');
});
