import { test, expect, type Browser, type Page } from '@playwright/test';

// Integration step 6 – Upload receipt as a guest (US-34, US-35, US-37) with the FAKE Distill
// (DISTILL_CLIENT=fake in playwright.config.ts): never the real Distill.
// Seed: Fernanda and Inês are both in "My building, Rua Brito Capelo". Password "ondevai" for everyone.

async function logInAs(browser: Browser, email: string): Promise<Page> {
  const context = await browser.newContext();
  const page = await context.newPage();
  await page.goto('/login');
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password').fill('ondevai');
  await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();
  await expect(page).toHaveURL('/dashboard');
  return page;
}

function dateInTwoDays(): string {
  const date = new Date(Date.now() + 2 * 24 * 60 * 60 * 1000);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
}

/** Fernanda posts a request for her building group; Inês accepts it. Returns the request id. */
async function acceptedRequest(fernanda: Page, ines: Page): Promise<string> {
  await fernanda.goto('/requests/new');
  await fernanda.getByRole('group', { name: 'Item 1' }).getByLabel('Product').fill('Arroz agulha');
  await fernanda.getByLabel('Deadline date (dd/mm/yyyy)').fill(dateInTwoDays());
  await fernanda.getByLabel('Time (hh:mm)').fill('18:00');
  await fernanda.getByLabel('Everyone').uncheck();
  await fernanda.getByLabel('Group: My building, Rua Brito Capelo').check();
  await fernanda.getByRole('button', { name: 'Post request' }).click();
  await expect(fernanda).toHaveURL(/\/requests\/\d+$/);
  const requestId = fernanda.url().split('/').pop() ?? '';

  await ines.goto(`/bring-along/requests/${requestId}`);
  await ines.getByRole('button', { name: 'Accept request' }).click();
  await expect(ines).toHaveURL(`/deliveries/${requestId}`);
  return requestId;
}

/** Inês taps "Upload receipt" and lands on the fake Distill page. */
async function uploadReceipt(ines: Page): Promise<void> {
  await ines.getByRole('button', { name: 'Upload receipt' }).click();
  await expect(ines).toHaveURL(/\/dev\/fake-distill\/guest\/gs_fake_[0-9a-f]+$/);
  await expect(ines.getByText('Fake Distill – development only')).toBeVisible();
}

test('Inês uploads her receipt through the fake Distill: receipt received, Fernanda sees it bought and checked', async ({ browser }) => {
  test.setTimeout(60_000);
  const fernanda = await logInAs(browser, 'fernanda@example.com');
  const ines = await logInAs(browser, 'ines@example.com');
  const requestId = await acceptedRequest(fernanda, ines);

  // the payment can still be reported by hand next to it (the simulated fallback stays)
  await expect(ines.getByText('No receipt? Report the payment in Next step.')).toBeVisible();
  await uploadReceipt(ines);
  await ines.getByRole('button', { name: 'Send', exact: true }).click();

  // back on the clean task page, with one message
  await expect(ines).toHaveURL(`/deliveries/${requestId}`);
  await expect(ines.getByRole('status').filter({ hasText: 'Receipt received' })).toBeVisible();
  await expect(ines.locator('.page-header .badge')).toHaveText('Bought');
  await expect(ines.getByRole('main')).toContainText('receipt checked by Distill');
  await expect(ines.getByRole('button', { name: 'Upload receipt' })).toHaveCount(0);

  await fernanda.goto(`/requests/${requestId}`);
  await expect(fernanda.locator('.page-header .badge')).toHaveText('Bought');
  await expect(fernanda.getByRole('main')).toContainText('receipt checked by Distill');
});

test('When the 10 minutes run out, nothing is saved and Inês can upload again', async ({ browser }) => {
  test.setTimeout(60_000);
  const fernanda = await logInAs(browser, 'fernanda@example.com');
  const ines = await logInAs(browser, 'ines@example.com');
  const requestId = await acceptedRequest(fernanda, ines);

  await uploadReceipt(ines);
  await ines.getByRole('button', { name: 'Let time run out' }).click();

  await expect(ines).toHaveURL(`/deliveries/${requestId}`);
  await expect(ines.getByRole('status').filter({ hasText: 'Your 10 minutes ran out. Nothing was saved.' })).toBeVisible();
  await expect(ines.locator('.page-header .badge')).toHaveText('Accepted by a helper');
  await expect(ines.getByRole('button', { name: 'Upload receipt' })).toBeVisible();
  await expect(ines.getByText('Waiting for the receipt from Distill')).toHaveCount(0);
});
