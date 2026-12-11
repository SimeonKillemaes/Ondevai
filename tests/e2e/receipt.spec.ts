import { test, expect, type Browser, type Page, type TestInfo } from '@playwright/test';
import { mkdirSync } from 'node:fs';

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
async function acceptedRequest(fernanda: Page, ines: Page, items: Array<[string, string?]> = [['Arroz agulha']]): Promise<string> {
  await fernanda.goto('/requests/new');
  for (const [index, [product, brand]] of items.entries()) {
    if (index > 0) await fernanda.getByRole('button', { name: '+ Add item' }).click();
    const item = fernanda.getByRole('group', { name: `Item ${index + 1}` });
    await item.getByLabel('Product').fill(product);
    if (brand) await item.getByLabel('Brand (optional)').fill(brand); // rule stays "Other brand is fine"
  }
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

const SCREENSHOTS = 'docs/screenshots/integration';

/** Screenshots for the report: only in the desktop run, so the phone run does not overwrite them. */
async function screenshot(page: Page, testInfo: TestInfo, name: string): Promise<void> {
  if (testInfo.project.name !== 'desktop') return;
  mkdirSync(SCREENSHOTS, { recursive: true });
  await page.screenshot({ path: `${SCREENSHOTS}/${name}.png`, fullPage: true });
}

/** Nothing sticks out sideways (works at 360 px). */
async function expectNoSidewaysScroll(page: Page): Promise<void> {
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
}

test('Use case 2 in full: Inês sends, Fernanda sees what was bought, other brand and not available, then marks it paid', async ({ browser }, testInfo) => {
  test.setTimeout(90_000);
  const fernanda = await logInAs(browser, 'fernanda@example.com');
  const ines = await logInAs(browser, 'ines@example.com');
  // the fake receipt: item 1 bought, item 2 another brand, item 3 not available
  const requestId = await acceptedRequest(fernanda, ines, [['Arroz agulha'], ['Ovos', 'Continente'], ['Pão de forma']]);

  await expect(ines.getByText('Scan your receipt in Distill. You have 10 minutes; the photo is deleted afterwards.')).toBeVisible();
  await screenshot(ines, testInfo, '01-task-page-before-sending');
  await uploadReceipt(ines);
  await expectNoSidewaysScroll(ines);
  await screenshot(ines, testInfo, '02-fake-guest-page');
  await ines.getByRole('button', { name: 'Send', exact: true }).click();

  // the helper: the same overview, and what Fernanda will repay (€1.99 + €1.49)
  await expect(ines).toHaveURL(`/deliveries/${requestId}`);
  await expect(ines.getByText('Fernanda will repay €3.48.')).toBeVisible();

  // the requester: badge, every outcome, the amount
  await fernanda.goto(`/requests/${requestId}`);
  const overview = fernanda.getByRole('region', { name: 'What Inês bought' });
  await expect(overview.getByText('Checked by receipt')).toBeVisible();
  await expect(overview).toContainText('Store on the receipt: CONTINENTE MATOSINHOS'); // as printed, not checked
  await expect(overview).toContainText('ARROZ AGULHA');
  await expect(overview).toContainText('Asked: Ovos (Continente)');
  await expect(overview).toContainText('Taken: OVOS MARCA CONTINENTE');
  await expect(overview.getByText('Other brand', { exact: true })).toBeVisible();
  await expect(overview.getByText('Not available', { exact: true })).toBeVisible();
  await expect(overview.locator('.receipt-total__amount')).toHaveText('€3.48');
  await expect(overview).not.toContainText('€8.48'); // the receipt total, with Inês's own shopping
  await expectNoSidewaysScroll(fernanda);
  await screenshot(fernanda, testInfo, '03-requester-overview');

  await fernanda.goto('/requests');
  await expect(fernanda.locator(`a[href="/requests/${requestId}"]`).getByText('Receipt checked')).toBeVisible();
  await screenshot(fernanda, testInfo, '05-list-with-receipt-badge');

  // the existing flow goes on: delivered, then Fernanda confirms she paid
  await ines.getByRole('button', { name: 'Mark as delivered' }).click();
  await fernanda.goto(`/requests/${requestId}`);
  await fernanda.getByRole('button', { name: 'I have paid and received my groceries' }).click();
  await expect(fernanda.getByText('Thank you! Your helper now confirms that they received the payment.')).toBeVisible();
});

test('A refused receipt: Inês sees why and what to do next', async ({ browser }, testInfo) => {
  test.setTimeout(60_000);
  const fernanda = await logInAs(browser, 'fernanda@example.com');
  const ines = await logInAs(browser, 'ines@example.com');
  const requestId = await acceptedRequest(fernanda, ines);

  await uploadReceipt(ines);
  await ines.getByRole('button', { name: 'Send a receipt from before acceptance' }).click();

  await expect(ines).toHaveURL(`/deliveries/${requestId}`);
  const card = ines.getByRole('region', { name: 'Receipt' });
  await expect(card).toContainText('The receipt is from before you accepted the request.');
  await expect(card).toContainText('Upload the receipt of this shopping trip, or report the payment instead.');
  await expectNoSidewaysScroll(ines);
  await screenshot(ines, testInfo, '04-helper-refusal-message');
});
