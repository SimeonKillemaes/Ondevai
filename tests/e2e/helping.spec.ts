import { test, expect, type Browser, type Page } from '@playwright/test';

// Flow 3 – Helping (US-07/08, US-09, US-10, US-12, first part of US-16).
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

test('Inês accepts, shops, pays at the till and delivers; Fernanda sees every step', async ({ browser }) => {
  const fernanda = await logInAs(browser, 'fernanda@example.com');
  const requestId = await fernandaPostsARequest(fernanda);
  const status = fernanda.locator('.page-header .badge');
  await expect(status).toHaveText('Waiting for a helper');

  // Inês finds it under "My groups" at her usual Continente, with a distance and no address
  const ines = await logInAs(browser, 'ines@example.com');
  await ines.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Help' }).click();
  await expect(ines.getByLabel('I am going to')).toHaveValue('1'); // Continente Matosinhos
  const card = ines.locator(`a[href^="/help/requests/${requestId}?"]`);
  await expect(card).toContainText('km from Continente Matosinhos');
  await expect(card).toContainText('Fernanda · 2 items · no estimate');
  await expect(card).not.toContainText('Brito Capelo');
  await card.click();

  // Accept the whole list: now she sees the address and the code
  await ines.getByRole('button', { name: 'Accept whole list' }).click();
  await expect(ines).toHaveURL(`/tasks/${requestId}`);
  await expect(ines.locator('.address')).toContainText('Rua Brito Capelo 210');
  const code = (await ines.locator('.code--large').textContent())?.trim() ?? '';
  expect(code).toMatch(/^[A-HJ-NP-Z2-9]{8}$/);

  await fernanda.reload();
  await expect(status).toHaveText('Accepted by a helper');
  await expect(fernanda.locator('.details')).toContainText('Inês Almeida');

  // Checklist: other brand for the milk, the bread as asked
  await expect(ines.getByRole('link', { name: 'Go to the till' })).toHaveCount(0);
  await ines.getByRole('group', { name: /Leite meio-gordo/ }).getByLabel('Other brand taken').check();
  await ines.getByRole('group', { name: /Pão de forma/ }).getByLabel('Bought').check();
  await ines.getByRole('button', { name: 'Save checklist' }).click();
  await expect(ines.getByText('2 of 2 items handled')).toBeVisible();

  // The till: first with someone else's card (refused), then with her own
  await ines.getByRole('link', { name: 'Go to the till' }).click();
  await expect(ines.getByText('Continente till – simulation')).toBeVisible();
  await expect(ines.getByLabel('Request code')).toHaveValue(code);
  await ines.getByLabel('Store').selectOption({ label: 'Continente Matosinhos' });
  await ines.getByLabel('Cartão Continente number').fill('2720002342108');
  await ines.getByLabel('Amount in €').fill('12,34');
  await ines.getByRole('button', { name: 'Pay' }).click();
  await expect(ines.locator('#card_number-error')).toHaveText('This card does not belong to the helper of this request.');

  await ines.getByLabel('Cartão Continente number').fill('2720 0048 15162');
  await ines.getByRole('button', { name: 'Pay' }).click();
  await expect(ines.getByRole('heading', { name: 'Payment registered' })).toBeVisible();
  await expect(ines.locator('.receipt__amount')).toHaveText('€12.34');

  await fernanda.reload();
  await expect(status).toHaveText('Bought');
  await expect(fernanda.locator('.details')).toContainText('€12.34 ✓ verified by Continente');

  // Delivered
  await ines.getByRole('link', { name: 'Back to your task' }).click();
  await ines.getByRole('button', { name: 'Mark as delivered' }).click();
  await expect(ines.getByText('Marked as delivered.')).toBeVisible();

  await fernanda.reload();
  await expect(status).toHaveText('Delivered');
});

test("a group-only request is 'not found' for someone outside the group", async ({ browser }) => {
  const marta = await logInAs(browser, 'marta@example.com');

  const response = await marta.goto('/help/requests/1'); // Fernanda's request for her building group

  expect(response?.status()).toBe(404);
  await expect(marta.getByText('This request does not exist or is no longer open.')).toBeVisible();
});
