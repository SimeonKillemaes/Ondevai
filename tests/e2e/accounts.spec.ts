import { test, expect } from '@playwright/test';

// Flow 1 – Accounts (US-01). Runs against the test branch with the seed data
// (fernanda@example.com / ondevai) and the fake geocoder.

test('register a new user, log out, log in and see the dashboard', async ({ page }) => {
  const email = `e2e-${Date.now()}-${Math.floor(Math.random() * 100_000)}@example.com`;

  await page.goto('/');
  await page.getByRole('main').getByRole('link', { name: 'Create an account' }).click();
  await expect(page).toHaveURL('/register');

  await page.getByLabel('Name').fill('Teresa Nunes');
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password').fill('teresa1');
  await page.getByLabel('Street address').fill('Rua Roberto Ivens 100');
  await page.getByLabel('Postcode').fill('4450-249');
  await page.getByLabel('My usual Continente').selectOption({ label: 'Continente Matosinhos' });
  await page.getByRole('button', { name: 'Create account' }).click();

  await expect(page).toHaveURL('/dashboard');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Hello, Teresa');

  await page.getByRole('button', { name: 'Log out' }).click();
  await expect(page).toHaveURL('/');
  await expect(page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Log in' })).toBeVisible();

  await page.goto('/login');
  await page.getByLabel('Email').fill(email.toUpperCase());
  await page.getByLabel('Password').fill('teresa1');
  await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();

  await expect(page).toHaveURL('/dashboard');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Hello, Teresa');
});

test('registration errors are shown next to the fields and values are kept', async ({ page }) => {
  await page.goto('/register');
  await page.getByLabel('Name').fill('Teresa Nunes');
  await page.getByLabel('Email').fill('fernanda@example.com'); // already registered
  await page.getByLabel('Password').fill('abc'); // too short
  await page.getByRole('button', { name: 'Create account' }).click();

  await expect(page.locator('#email-error')).toHaveText('An account with this email address already exists.');
  await expect(page.locator('#password-error')).toHaveText('Use at least 5 characters.');
  await expect(page.getByLabel('Email')).toHaveAttribute('aria-invalid', 'true');
  await expect(page.getByLabel('Name')).toHaveValue('Teresa Nunes');
  await expect(page.getByLabel('Password')).toHaveValue('');
});

test('the postcode gets its dash while typing and can still be corrected', async ({ page }) => {
  await page.goto('/register');
  const postcode = page.getByLabel('Postcode');

  await postcode.pressSequentially('4450');
  await expect(postcode).toHaveValue('4450-');

  await postcode.pressSequentially('068');
  await expect(postcode).toHaveValue('4450-068');

  // deleting the last 3 digits also removes the dash, and it does not come back while deleting
  for (let i = 0; i < 3; i++) await postcode.press('Backspace');
  await expect(postcode).toHaveValue('4450');
  await postcode.press('Backspace');
  await expect(postcode).toHaveValue('445');
});

test('a failed log in shows one generic error', async ({ page }) => {
  await page.goto('/login');
  await page.getByLabel('Email').fill('fernanda@example.com');
  await page.getByLabel('Password').fill('wrong-password');
  await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();

  await expect(page).toHaveURL('/login');
  await expect(page.getByRole('alert')).toHaveText('Wrong email or password.');
  await expect(page.getByLabel('Email')).toHaveValue('fernanda@example.com');
});

test('pages behind log in send visitors to the log-in page', async ({ page }) => {
  await page.goto('/dashboard');

  await expect(page).toHaveURL('/login');
  await expect(page.getByText('Please log in to continue.')).toBeVisible();
});
