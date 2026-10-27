import { test, expect, type Page } from '@playwright/test';

// Flow 2 – Requests, requester side (US-02/03, US-04, US-05, US-14, US-22).
// Seed: fernanda@example.com and ines@example.com, password "ondevai"; request 1 belongs to Fernanda.

async function logIn(page: Page, email: string): Promise<void> {
  await page.goto('/login');
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password').fill('ondevai');
  await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();
  await expect(page).toHaveURL('/dashboard');
}

/** A deadline two days from now at 18:00, as the date picker expects it (YYYY-MM-DDTHH:MM). */
function deadlineInTwoDays(): string {
  const date = new Date(Date.now() + 2 * 24 * 60 * 60 * 1000);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T18:00`;
}

test('Fernanda creates a request with two items, finds it in My requests and cancels it', async ({ page }) => {
  await logIn(page, 'fernanda@example.com');
  await page.getByRole('main').getByRole('link', { name: 'New request' }).click();
  await expect(page).toHaveURL('/requests/new');

  // Item 1: with a brand, so the brand rule appears
  const item1 = page.getByRole('group', { name: 'Item 1' });
  await item1.getByLabel('Product').fill('Leite meio-gordo 1 L');
  await expect(item1.getByLabel('If this brand is not available')).toBeHidden();
  await item1.getByLabel('Brand (optional)').fill('Mimosa');
  await item1.getByLabel('If this brand is not available').selectOption({ label: 'Only this brand' });

  // Item 2: no brand, so no rule
  await page.getByRole('button', { name: '+ Add item' }).click();
  const item2 = page.getByRole('group', { name: 'Item 2' });
  await item2.getByLabel('Product').fill('Bananas da Madeira (1 kg)');
  await item2.getByLabel('Quantity').fill('2');
  await expect(item2.getByLabel('If this brand is not available')).toBeHidden();

  // Her usual Continente is already checked
  await expect(page.getByLabel('Continente Matosinhos', { exact: true })).toBeChecked();
  await page.getByLabel('Deadline').fill(deadlineInTwoDays());
  await page.getByLabel('Estimated total in € (optional)').fill('12,50');
  await expect(page.getByLabel('Everyone')).toBeChecked();

  await page.getByRole('button', { name: 'Post request' }).click();

  // Detail page of the new request
  await expect(page).toHaveURL(/\/requests\/\d+$/);
  await expect(page.getByText('Your request has been posted.')).toBeVisible();
  await expect(page.locator('.page-header .badge')).toHaveText('Waiting for a helper');
  await expect(page.getByText('Leite meio-gordo 1 L')).toBeVisible();
  await expect(page.getByText('Mimosa · only this brand')).toBeVisible();
  await expect(page.getByText('€12.50')).toBeVisible();
  const detailUrl = page.url();
  const code = (await page.locator('.details .code').textContent())?.trim() ?? '';
  expect(code).toMatch(/^[A-HJ-NP-Z2-9]{8}$/);

  // My requests shows it under Active
  await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'My requests' }).click();
  const card = page.getByRole('link').filter({ hasText: code });
  await expect(card).toContainText('Waiting for a helper');
  await expect(card).toContainText('2 items');
  await card.click();
  await expect(page).toHaveURL(detailUrl);

  // Cancel, with confirmation
  await page.getByRole('link', { name: 'Cancel request' }).click();
  await expect(page.getByRole('heading', { name: 'Cancel this request?' })).toBeVisible();
  await page.getByRole('button', { name: 'Yes, cancel request' }).click();

  await expect(page).toHaveURL(detailUrl);
  await expect(page.getByText('Your request has been cancelled.')).toBeVisible();
  await expect(page.locator('.page-header .badge')).toHaveText('Cancelled');
  await expect(page.getByRole('link', { name: 'Cancel request' })).toHaveCount(0);
});

test('form errors are shown and the entered items are kept', async ({ page }) => {
  await logIn(page, 'fernanda@example.com');
  await page.goto('/requests/new');

  await page.getByRole('group', { name: 'Item 1' }).getByLabel('Product').fill('Café Lote Chávena 250 g');
  await page.getByLabel('Continente Matosinhos', { exact: true }).uncheck(); // no store
  await page.getByLabel('Estimated total in € (optional)').fill('0');
  // no deadline
  await page.getByRole('button', { name: 'Post request' }).click();

  await expect(page.getByRole('alert')).toHaveText('Please correct the fields marked below.');
  await expect(page.locator('#stores-error')).toHaveText('Choose at least one store.');
  await expect(page.locator('#deadline-error')).toHaveText('Choose a date and time.');
  await expect(page.locator('#estimated_total-error')).toHaveText('The estimated total must be more than €0.');
  await expect(page.getByRole('group', { name: 'Item 1' }).getByLabel('Product')).toHaveValue('Café Lote Chávena 250 g');
});

test("another user gets 'not found' for someone else's request", async ({ page }) => {
  await logIn(page, 'ines@example.com');

  const response = await page.goto('/requests/1'); // Fernanda's request

  expect(response?.status()).toBe(404);
  await expect(page.getByText('This request does not exist.')).toBeVisible();
});
