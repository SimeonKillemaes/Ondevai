import { test, expect, type Browser, type Page } from '@playwright/test';

// Full regression test (step 9): the whole MVP in one go, on desktop and at 360 px phone width.
// A brand-new user asks; Inês (seed, card linked) helps. Password of the seed users: "ondevai".
//
// Points: Inês has a weekly limit of 5 rewarded deliveries. One Playwright run credits her 4 times
// (the journey in helping.spec.ts and this test, each on desktop and phone), so this test still earns points.

async function newPage(browser: Browser): Promise<Page> {
  // Each person gets their own browser context: separate cookies, like separate phones
  const context = await browser.newContext({ permissions: ['clipboard-read', 'clipboard-write'] });
  return context.newPage();
}

function dateInTwoDays(): string {
  const date = new Date(Date.now() + 2 * 24 * 60 * 60 * 1000);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
}

test('register → group request → join by invite link → accept, shop, pay, deliver → confirm → points → rate → leave', async ({ browser }) => {
  test.setTimeout(120_000);
  const project = test.info().project.name;
  const email = `regression-${project}-${Date.now()}@example.com`;
  const groupName = `Prédio Rua Roberto Ivens (${project})`;

  // 1. A new user registers
  const beatriz = await newPage(browser);
  await beatriz.goto('/register');
  await beatriz.getByLabel('Name').fill('Beatriz Sousa');
  await beatriz.getByLabel('Email').fill(email);
  await beatriz.getByLabel('Password').fill('beatriz1');
  await beatriz.getByLabel('Street address').fill('Rua Roberto Ivens 300');
  await beatriz.getByLabel('Postcode').fill('4450-251');
  await beatriz.getByLabel('My usual Continente').selectOption({ label: 'Continente Matosinhos' });
  await beatriz.getByRole('button', { name: 'Create account' }).click();
  await expect(beatriz).toHaveURL('/dashboard');
  await expect(beatriz.getByRole('heading', { level: 1 })).toHaveText('Hello, Beatriz');

  // 2. She creates a private group (a new user has no group yet) and takes the invite link
  await beatriz.goto('/groups/new');
  await beatriz.getByLabel('Group name').fill(groupName);
  await beatriz.getByRole('button', { name: 'Create group' }).click();
  await expect(beatriz).toHaveURL(/\/groups\/\d+$/);
  const groupUrl = new URL(beatriz.url()).pathname;
  const inviteLink = await beatriz.getByRole('textbox', { name: 'Invite link' }).inputValue();

  // 3. She posts a request shared only with that group
  await beatriz.goto('/requests/new');
  await beatriz.getByRole('group', { name: 'Item 1' }).getByLabel('Product').fill('Azeite virgem extra 75 cl');
  await beatriz.getByLabel('Deadline date (dd/mm/yyyy)').fill(dateInTwoDays());
  await beatriz.getByLabel('Time (hh:mm)').fill('20:00');
  await beatriz.getByLabel('Estimated total in € (optional)').fill('15');
  await beatriz.getByLabel('Everyone').uncheck();
  await beatriz.getByLabel(`Group: ${groupName}`).check();
  await beatriz.getByRole('button', { name: 'Post request' }).click();
  await expect(beatriz).toHaveURL(/\/requests\/\d+$/);
  const requestId = beatriz.url().split('/').pop() ?? '';
  const status = beatriz.locator('.page-header .badge');
  await expect(status).toHaveText('Waiting for a helper');

  // 4. Inês opens the invite link while logged out, logs in, comes back and joins
  const ines = await newPage(browser);
  await ines.goto(inviteLink);
  await expect(ines).toHaveURL('/login');
  await ines.getByLabel('Email').fill('ines@example.com');
  await ines.getByLabel('Password').fill('ondevai');
  await ines.getByRole('main').getByRole('button', { name: 'Log in' }).click();
  await expect(ines).toHaveURL(new URL(inviteLink).pathname);
  await ines.getByRole('button', { name: 'Join group' }).click();
  await expect(ines).toHaveURL(groupUrl);

  // 5. She finds the request under My groups and accepts it
  await ines.goto('/bring-along?store=1&tab=groups');
  const card = ines.locator(`a[href^="/bring-along/requests/${requestId}?"]`);
  await expect(card).toContainText('Beatriz · 1 item · about €15.00');
  await expect(card.locator('.group-chip')).toHaveText([groupName]);
  await card.click();
  await ines.getByRole('button', { name: 'Accept request' }).click();
  await expect(ines).toHaveURL(`/deliveries/${requestId}`);
  await expect(ines.locator('.address')).toContainText('Rua Roberto Ivens 300');

  // 6. Checklist, then the payment at the till (Continente confirmation – simulation)
  await ines.getByRole('group', { name: /Azeite virgem extra/ }).getByLabel('Bought').check();
  await ines.getByRole('button', { name: 'Save checklist' }).click();
  await expect(ines.getByText('1 of 1 items handled')).toBeVisible();
  await expect(ines.getByText('Continente confirmation – simulation')).toBeVisible();
  await ines.getByLabel('Amount paid in €').fill('15,60');
  await ines.getByLabel('Yes', { exact: true }).check();
  await ines.getByRole('button', { name: 'Report payment' }).click();
  await expect(ines.getByText('Continente confirmed your payment (simulation).')).toBeVisible();

  // 7. Delivered
  await ines.getByRole('button', { name: 'Mark as delivered' }).click();
  await expect(ines.getByText('Marked as delivered.')).toBeVisible();
  await beatriz.reload();
  await expect(status).toHaveText('Delivered');
  await expect(beatriz.locator('.details')).toContainText('€15.60 ✓ confirmed by Continente (simulation)');

  // 8. Both confirm; Inês gets 100 points for this delivery
  await beatriz.getByRole('button', { name: 'I have paid and received my groceries' }).click();
  await expect(beatriz.getByText('Waiting for Inês to confirm that the payment arrived.')).toBeVisible();
  await ines.reload();
  await ines.getByRole('button', { name: 'Payment received' }).click();
  await expect(ines.locator('.points-result')).toHaveText('+100 points');
  await ines.goto('/rewards');
  const newestRow = ines.locator('.table tbody tr').first();
  await expect(newestRow).toContainText('Delivery for Beatriz');
  await expect(newestRow).toContainText('+100');
  await beatriz.reload();
  await expect(status).toHaveText('Closed');

  // 9. Both rate each other
  await beatriz.getByLabel('5 – excellent').check();
  await beatriz.getByRole('button', { name: 'Send rating' }).click();
  await expect(beatriz.getByText('You rated Inês')).toBeVisible();
  await ines.goto(`/deliveries/${requestId}`);
  await ines.getByLabel('5 – excellent').check();
  await ines.getByRole('button', { name: 'Send rating' }).click();
  await expect(ines.getByText('You rated Beatriz')).toBeVisible();

  // 10. Beatriz leaves the group: Inês, the only member left, becomes admin; the closed request is not affected
  await beatriz.goto(groupUrl);
  await beatriz.getByRole('link', { name: 'Leave group' }).click();
  await expect(beatriz.getByRole('main')).not.toContainText('will be cancelled');
  await beatriz.getByRole('button', { name: 'Yes, leave group' }).click();
  await expect(beatriz.getByRole('status')).toContainText('You left the group.');
  expect((await beatriz.goto(groupUrl))?.status()).toBe(404);
  await beatriz.goto(`/requests/${requestId}`);
  await expect(status).toHaveText('Closed');

  await ines.goto(groupUrl);
  await expect(ines.locator('.member-list')).toContainText('Inês (you)');
  await expect(ines.locator('.member-list')).toContainText('Admin');
  await expect(ines.locator('.member-list')).not.toContainText('Beatriz');
});
