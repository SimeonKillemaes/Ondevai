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
  await expect(card).not.toContainText('Brito Capelo 210'); // never the address (the group name may contain the street)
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

test('Inês accepts, shops, reports the payment, delivers; both confirm, Inês gets 100 points and they rate each other', async ({ browser }) => {
  // The whole journey from posting to rating takes about 25 s: more than the default limit of 30 s allows for a slow moment
  test.setTimeout(90_000);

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

  // --- Flow 4: closing, points and rating ---

  // Inês's balance before closing (other test runs may already have added points)
  const balance = async (): Promise<number> => {
    await ines.goto('/rewards');
    return Number((await ines.locator('.balance__points').textContent())?.replace(/\D/g, ''));
  };
  const before = await balance();

  // Inês cannot confirm before Fernanda
  await ines.goto(`/deliveries/${requestId}`);
  await expect(ines.getByRole('button', { name: 'Payment received' })).toHaveCount(0);

  // Fernanda pays Inês back and confirms
  await expect(fernanda.getByText('€12.34 ✓ confirmed by Continente (simulation)').first()).toBeVisible();
  await fernanda.getByRole('button', { name: 'I have paid and received my groceries' }).click();
  await expect(fernanda.getByText('Waiting for Inês to confirm that the payment arrived.')).toBeVisible();

  // Inês confirms: the request closes and she gets 100 points
  await ines.reload();
  await ines.getByRole('button', { name: 'Payment received' }).click();
  await expect(ines.locator('.points-result')).toHaveText('+100 points');
  expect(await balance()).toBe(before + 100);
  await expect(ines.locator('.table tbody tr').first()).toContainText('Fernanda');
  await expect(ines.locator('.table tbody tr').first()).toContainText('Continente Matosinhos');
  await expect(ines.locator('.table tbody tr').first()).toContainText('+100');

  await fernanda.reload();
  await expect(status).toHaveText('Closed');

  // Both rate each other once, with real radio buttons
  await fernanda.getByLabel('5 – excellent').check();
  await fernanda.getByLabel('Comment (optional)').fill('Brought everything, thank you!');
  await fernanda.getByRole('button', { name: 'Send rating' }).click();
  await expect(fernanda.getByText('You rated Inês')).toBeVisible();
  await expect(fernanda.getByRole('button', { name: 'Send rating' })).toHaveCount(0);

  await ines.goto(`/deliveries/${requestId}`);
  await expect(ines.getByText('Fernanda rated you')).toBeVisible();
  await expect(ines.getByText('“Brought everything, thank you!”')).toBeVisible();
  await ines.getByLabel('4 – good').check();
  await ines.getByRole('button', { name: 'Send rating' }).click();
  await expect(ines.getByText('You rated Fernanda')).toBeVisible();

  await fernanda.reload();
  await expect(fernanda.getByText('Inês rated you')).toBeVisible();
  // the averages next to the names, e.g. "★ 4.7 · 3 ratings"
  await expect(fernanda.locator('.details .rating')).toContainText(/★ \d\.\d · \d+ ratings/);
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
