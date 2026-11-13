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

/** The date two days from now, as typed in the form: dd/mm/yyyy (day first). */
function dateInTwoDays(): string {
  const date = new Date(Date.now() + 2 * 24 * 60 * 60 * 1000);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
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
  await page.getByLabel('Deadline date (dd/mm/yyyy)').fill(dateInTwoDays());
  await page.getByLabel('Time (hh:mm)').fill('18:00');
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
  const code = (await page.locator('.request-code .code').textContent())?.trim() ?? '';
  expect(code).toMatch(/^[A-HJ-NP-Z2-9]{8}$/);

  // My requests shows it under Active
  await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Requests' }).click();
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

test('"Every store" checks all stores at once and follows the boxes', async ({ page }) => {
  await logIn(page, 'fernanda@example.com');
  await page.goto('/requests/new');
  const stores = page.locator('input[name="stores[]"]');
  const every = page.getByLabel('Every store');

  await every.check();
  await expect(stores).toHaveCount(8);
  for (const box of await stores.all()) await expect(box).toBeChecked();

  // unchecking one store unchecks "Every store"; checking it again checks it again
  await page.getByLabel('Continente Antas').uncheck();
  await expect(every).not.toBeChecked();
  await page.getByLabel('Continente Antas').check();
  await expect(every).toBeChecked();

  await every.uncheck();
  for (const box of await stores.all()) await expect(box).not.toBeChecked();
});

test('form errors are shown and the entered items are kept', async ({ page }) => {
  await logIn(page, 'fernanda@example.com');
  await page.goto('/requests/new');

  await page.getByRole('group', { name: 'Item 1' }).getByLabel('Product').fill('Café Lote Chávena 250 g');
  await page.getByLabel('Continente Matosinhos', { exact: true }).uncheck(); // no store
  await page.getByLabel('Estimated total in € (optional)').fill('0');
  // no deadline
  await page.getByRole('button', { name: 'Post request' }).click();

  // the error summary counts the fields and links to each message (step 10)
  await expect(page.getByRole('alert')).toContainText(/Please correct these \d+ fields:/);
  await expect(page.locator('#stores-error')).toHaveText('Choose at least one store.');
  await expect(page.locator('#deadline_date-error')).toHaveText('Enter the date as dd/mm/yyyy, for example 02/11/2026.');
  await expect(page.locator('#deadline_time-error')).toHaveText('Enter the time as hh:mm (24-hour clock), for example 18:00.');
  await expect(page.locator('#estimated_total-error')).toHaveText('The estimated total must be more than €0.');
  await expect(page.getByRole('group', { name: 'Item 1' }).getByLabel('Product')).toHaveValue('Café Lote Chávena 250 g');
});

test("another user gets 'not found' for someone else's request", async ({ page }) => {
  await logIn(page, 'ines@example.com');

  const response = await page.goto('/requests/1'); // Fernanda's request

  expect(response?.status()).toBe(404);
  await expect(page.getByText('This request does not exist.')).toBeVisible();
});

test('date and time get their / and : while typing, day first', async ({ page }) => {
  await logIn(page, 'fernanda@example.com');
  await page.goto('/requests/new');
  const date = page.getByLabel('Deadline date (dd/mm/yyyy)');
  const time = page.getByLabel('Time (hh:mm)');

  await date.pressSequentially('02112026');
  await expect(date).toHaveValue('02/11/2026');

  await date.fill('');
  await date.pressSequentially('2/11/2026'); // typing the slash yourself after one digit pads it
  await expect(date).toHaveValue('02/11/2026');

  await time.pressSequentially('1800');
  await expect(time).toHaveValue('18:00');
});

test('Fernanda changes her open request; the code stays the same', async ({ page }) => {
  await logIn(page, 'fernanda@example.com');

  // A fresh request of her own, so the test can run again on the same database
  await page.goto('/requests/new');
  await page.getByRole('group', { name: 'Item 1' }).getByLabel('Product').fill('Arroz carolino 1 kg');
  await page.getByLabel('Deadline date (dd/mm/yyyy)').fill(dateInTwoDays());
  await page.getByLabel('Time (hh:mm)').fill('18:00');
  await page.getByRole('button', { name: 'Post request' }).click();
  await expect(page).toHaveURL(/\/requests\/\d+$/);
  const detailUrl = page.url();
  const code = (await page.locator('.request-code .code').textContent())?.trim() ?? '';

  await page.getByRole('link', { name: 'Edit request' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText(code);
  // the form is filled in with the current request
  await expect(page.getByRole('group', { name: 'Item 1' }).getByLabel('Product')).toHaveValue('Arroz carolino 1 kg');
  await expect(page.getByLabel('Time (hh:mm)')).toHaveValue('18:00');

  await page.getByRole('group', { name: 'Item 1' }).getByLabel('Quantity').fill('2');
  await page.getByRole('button', { name: '+ Add item' }).click();
  await page.getByRole('group', { name: 'Item 2' }).getByLabel('Product').fill('Feijão encarnado');
  await page.getByLabel('Time (hh:mm)').fill('20:30');
  await page.getByRole('button', { name: 'Save changes' }).click();

  await expect(page).toHaveURL(detailUrl);
  await expect(page.getByText('Your changes have been saved.')).toBeVisible();
  await expect(page.getByText('Feijão encarnado')).toBeVisible();
  await expect(page.locator('.item-list-view li').first()).toContainText('2 ×');
  await expect(page.locator('.details')).toContainText('20:30');
  await expect(page.locator('.request-code .code')).toHaveText(code);
});

test('a closed request has no Edit button and its edit page is refused', async ({ page }) => {
  await logIn(page, 'fernanda@example.com');

  await page.goto('/requests/4'); // Fernanda's closed seed request
  await expect(page.getByRole('link', { name: 'Edit request' })).toHaveCount(0);

  await page.goto('/requests/4/edit');
  await expect(page).toHaveURL('/requests/4');
  await expect(page.getByText('This request can no longer be changed.')).toBeVisible();
});
