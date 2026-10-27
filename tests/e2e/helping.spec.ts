import { test, expect, type Browser, type Page } from '@playwright/test';

// Flow 3 – Bring along (US-07/08, US-09, US-10, US-12, US-13, first part of US-16).
// Seed: Fernanda and Inês are both in "My building, Rua Brito Capelo"; Inês has card 2720004815162;
// Marta is in no group. Password "ondevai" for everyone.

async function logInAs(browser: Browser, email: string): Promise<Page> {
  // Each person gets their own browser context: separate cookies, like separate phones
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

/** Fernanda posts a fresh request for her building group only; returns its id. */
async function fernandaPostsARequest(fernanda: Page): Promise<string> {
  await fernanda.goto('/requests/new');
  const item1 = fernanda.getByRole('group', { name: 'Item 1' });
  await item1.getByLabel('Product').fill('Leite meio-gordo 1 L');
  await item1.getByLabel('Brand (optional)').fill('Mimosa'); // rule stays "Other brand is fine"
  await fernanda.getByRole('button', { name: '+ Add item' }).click();
  await fernanda.getByRole('group', { name: 'Item 2' }).getByLabel('Product').fill('Pão de forma');
  await fernanda.getByLabel('Deadline date (dd/mm/yyyy)').fill(dateInTwoDays());
  await fernanda.getByLabel('Time (hh:mm)').fill('18:00');
  await fernanda.getByLabel('Everyone').uncheck();
  await fernanda.getByLabel('Group: My building, Rua Brito Capelo').check();
  await fernanda.getByRole('button', { name: 'Post request' }).click();
  await expect(fernanda).toHaveURL(/\/requests\/\d+$/);
  return fernanda.url().split('/').pop() ?? '';
}

/** Inês finds the request under "Bring along", accepts it and completes the checklist. */
async function inesAcceptsAndShops(ines: Page, requestId: string): Promise<void> {
  await ines.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Bring along' }).click();
  await expect(ines.getByRole('heading', { level: 1 })).toHaveText('Lists to bring along');
  await expect(ines.getByLabel('I am going to')).toHaveValue('1'); // Continente Matosinhos
  const card = ines.locator(`a[href^="/bring-along/requests/${requestId}?"]`);
  await expect(card).toContainText('km from Continente Matosinhos');
  await expect(card).toContainText('Fernanda · 2 items · no estimate');
  await expect(card).not.toContainText('Brito Capelo');
  await card.click();

  // Accept the request: now she sees the address and the code
  await ines.getByRole('button', { name: 'Accept request' }).click();
  await expect(ines).toHaveURL(`/deliveries/${requestId}`);
  await expect(ines.locator('.address')).toContainText('Rua Brito Capelo 210');

  // No payment before the checklist is complete
  await expect(ines.getByRole('button', { name: 'Report payment' })).toHaveCount(0);
  await ines.getByRole('group', { name: /Leite meio-gordo/ }).getByLabel('Other brand taken').check();
  await ines.getByRole('group', { name: /Pão de forma/ }).getByLabel('Bought').check();
  await ines.getByRole('button', { name: 'Save checklist' }).click();
  await expect(ines.getByText('2 of 2 items handled')).toBeVisible();
}

test('Inês accepts, shops, reports the payment (confirmed by Continente) and delivers; Fernanda sees every step', async ({ browser }) => {
  const fernanda = await logInAs(browser, 'fernanda@example.com');
  const requestId = await fernandaPostsARequest(fernanda);
  const status = fernanda.locator('.page-header .badge');
  await expect(status).toHaveText('Waiting for a helper');

  const ines = await logInAs(browser, 'ines@example.com');
  await inesAcceptsAndShops(ines, requestId);

  await fernanda.reload();
  await expect(status).toHaveText('Accepted by a helper');
  await expect(fernanda.locator('.details')).toContainText('Inês Almeida');

  // Report the payment: the store is filled in (the request allows only one), card scanned
  await expect(ines.getByText('Continente confirmation – simulation')).toBeVisible();
  await expect(ines.getByLabel('Store where you paid')).toHaveValue('1');
  await ines.getByLabel('Amount paid in €').fill('12,34');
  await ines.getByRole('button', { name: 'Report payment' }).click();
  await expect(ines.locator('#card_scanned-error')).toHaveText('Choose whether you scanned your Cartão Continente.');
  await ines.getByLabel('Yes', { exact: true }).check();
  await ines.getByRole('button', { name: 'Report payment' }).click();
  await expect(ines.getByText('Continente confirmed your payment (simulation).')).toBeVisible();

  await fernanda.reload();
  await expect(status).toHaveText('Bought');
  await expect(fernanda.locator('.details')).toContainText('€12.34 ✓ confirmed by Continente (simulation)');

  // Delivered
  await ines.getByRole('button', { name: 'Mark as delivered' }).click();
  await expect(ines.getByText('Marked as delivered.')).toBeVisible();

  await fernanda.reload();
  await expect(status).toHaveText('Delivered');
});

test('a helper who forgot to scan the card can still continue, without points', async ({ browser }) => {
  const fernanda = await logInAs(browser, 'fernanda@example.com');
  const requestId = await fernandaPostsARequest(fernanda);
  const ines = await logInAs(browser, 'ines@example.com');
  await inesAcceptsAndShops(ines, requestId);

  await ines.getByLabel('Amount paid in €').fill('9,99');
  await ines.getByLabel('No, I forgot').check();
  await ines.getByRole('button', { name: 'Report payment' }).click();

  await expect(ines.getByText('Payment saved as not verified – no points for this delivery.')).toBeVisible();
  await expect(ines.getByRole('button', { name: 'Mark as delivered' })).toBeVisible();

  await fernanda.reload();
  await expect(fernanda.locator('.page-header .badge')).toHaveText('Bought');
  await expect(fernanda.locator('.details')).toContainText('€9.99 – not verified, no points');
});

test("a group-only request is 'not found' for someone outside the group", async ({ browser }) => {
  const marta = await logInAs(browser, 'marta@example.com');

  const response = await marta.goto('/bring-along/requests/1'); // Fernanda's request for her building group

  expect(response?.status()).toBe(404);
  await expect(marta.getByText('This request does not exist or is no longer open.')).toBeVisible();
});
