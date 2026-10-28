import { test, expect, type Browser, type Page } from '@playwright/test';

// Flow 5 – Groups (US-18 create, US-19 invite link, US-23 public groups, US-27 leave).
// Seed: Fernanda, Inês, Rui and Marta, password "ondevai". Rui is not in Fernanda's groups.
// The test database is reset once per run, and the desktop and phone runs share it,
// so every run creates its own group with a unique name.

async function newPage(browser: Browser): Promise<Page> {
  // Each person gets their own browser context (separate cookies, like separate phones);
  // clipboard access so "Copy link" can be checked
  const context = await browser.newContext({ permissions: ['clipboard-read', 'clipboard-write'] });
  return context.newPage();
}

async function logIn(page: Page, email: string): Promise<void> {
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password').fill('ondevai');
  await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();
}

async function logInAs(browser: Browser, email: string): Promise<Page> {
  const page = await newPage(browser);
  await page.goto('/login');
  await logIn(page, email);
  await expect(page).toHaveURL('/dashboard');
  return page;
}

function dateInTwoDays(): string {
  const date = new Date(Date.now() + 2 * 24 * 60 * 60 * 1000);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
}

/** Rui (not a member) does not see the request in either tab, nor via a direct URL. */
async function expectHiddenFrom(page: Page, requestId: string): Promise<void> {
  for (const tab of ['groups', 'all']) {
    await page.goto(`/bring-along?store=1&tab=${tab}`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Lists to bring along');
    await expect(page.locator(`a[href^="/bring-along/requests/${requestId}?"]`)).toHaveCount(0);
  }
  const response = await page.goto(`/bring-along/requests/${requestId}`);
  expect(response?.status()).toBe(404);
  await expect(page.getByRole('main')).toContainText('This request does not exist');
}

test('private group: invite link, group-only request, and leaving', async ({ browser }) => {
  test.setTimeout(90_000);
  const groupName = `Rua Nova 8 (${test.info().project.name})`;

  // 1. Fernanda creates a private group
  const fernanda = await logInAs(browser, 'fernanda@example.com');
  // Groups is in the menu on wider screens; on a phone it is on the dashboard
  const menuLink = fernanda.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Groups' });
  if (test.info().project.name === 'phone') {
    await expect(menuLink).toBeHidden();
    await fernanda.getByRole('link', { name: 'My groups' }).click();
  } else {
    await menuLink.click();
  }
  await expect(fernanda.getByRole('heading', { level: 1 })).toHaveText('My groups');
  await fernanda.getByRole('link', { name: 'Create a group' }).click();
  await fernanda.getByLabel('Group name').fill(groupName);
  await expect(fernanda.getByLabel('Private')).toBeChecked();
  await fernanda.getByRole('button', { name: 'Create group' }).click();
  await expect(fernanda).toHaveURL(/\/groups\/\d+$/);
  const groupUrl = new URL(fernanda.url()).pathname;
  await expect(fernanda.getByRole('heading', { level: 1 })).toHaveText(groupName);
  await expect(fernanda.locator('.member-list')).toContainText('Fernanda (you)');
  await expect(fernanda.locator('.member-list')).toContainText('Admin');

  // ... and copies the invite link (the full URL)
  const inviteLink = await fernanda.getByRole('textbox', { name: 'Invite link' }).inputValue();
  expect(inviteLink).toMatch(/^http:\/\/localhost:8000\/join\/[A-Za-z0-9]{12}$/);
  await fernanda.getByRole('button', { name: 'Copy link' }).click();
  await expect(fernanda.getByRole('button', { name: 'Copied' })).toBeVisible();
  expect(await fernanda.evaluate(() => navigator.clipboard.readText())).toBe(inviteLink);

  // 2. Inês opens the link while logged out: log in first, then back to the join page
  const ines = await newPage(browser);
  await ines.goto(inviteLink);
  await expect(ines).toHaveURL('/login');
  await expect(ines.getByRole('status')).toContainText(`Log in or create an account to join "${groupName}"`);
  await logIn(ines, 'ines@example.com');
  await expect(ines).toHaveURL(new URL(inviteLink).pathname);
  await expect(ines.getByRole('heading', { level: 1 })).toHaveText(groupName);
  await ines.getByRole('button', { name: 'Join group' }).click();
  await expect(ines).toHaveURL(groupUrl);
  await expect(ines.getByRole('status')).toContainText('You are now a member');
  await expect(ines.getByRole('textbox', { name: 'Invite link' })).toHaveCount(0); // only the admin sees the link

  // Joining twice has no effect
  await ines.goto(inviteLink);
  await expect(ines.getByRole('main')).toContainText('You are already a member of this group.');
  await expect(ines.getByRole('button', { name: 'Join group' })).toHaveCount(0);

  // 3. Fernanda posts a request for this group only
  await fernanda.goto('/requests/new');
  await fernanda.getByRole('group', { name: 'Item 1' }).getByLabel('Product').fill('Arroz carolino 1 kg');
  await fernanda.getByLabel('Continente Matosinhos').check();
  await fernanda.getByLabel('Deadline date (dd/mm/yyyy)').fill(dateInTwoDays());
  await fernanda.getByLabel('Time (hh:mm)').fill('19:00');
  await fernanda.getByLabel('Everyone').uncheck();
  await fernanda.getByLabel(`Group: ${groupName}`).check();
  await fernanda.getByRole('button', { name: 'Post request' }).click();
  await expect(fernanda).toHaveURL(/\/requests\/\d+$/);
  const requestId = fernanda.url().split('/').pop() ?? '';

  // My groups counts the requests you can bring along: 1 for Inês, 0 for Fernanda (it is her own)
  const groupCard = (page: Page) => page.locator(`a[href="${groupUrl}"]`);
  await ines.goto('/groups');
  await expect(groupCard(ines)).toContainText('2 members · 1 request to bring along');
  await fernanda.goto('/groups');
  await expect(groupCard(fernanda)).toContainText('nothing to bring along right now');
  await expect(groupCard(fernanda)).toContainText('Admin');

  // 4. Inês sees it under My groups and on the group page
  await ines.goto('/bring-along?store=1&tab=groups');
  const inesCard = ines.locator(`a[href^="/bring-along/requests/${requestId}?"]`);
  await expect(inesCard).toContainText('Fernanda · 1 item');
  await expect(inesCard.locator('.group-chip')).toHaveText([groupName]); // which group it belongs to
  await ines.goto(groupUrl);
  await expect(ines.locator(`a[href="/bring-along/requests/${requestId}"]`)).toBeVisible();

  // 5. Rui is not a member: not in either tab, not via the direct URL, no group page
  const rui = await logInAs(browser, 'rui@example.com');
  await expectHiddenFrom(rui, requestId);
  expect((await rui.goto(groupUrl))?.status()).toBe(404);

  // 6. Inês leaves the group (after a confirmation) and no longer sees the request
  await ines.goto(groupUrl);
  await ines.getByRole('link', { name: 'Leave group' }).click();
  await expect(ines.getByRole('heading', { level: 1 })).toHaveText(`Leave "${groupName}"?`);
  await ines.getByRole('button', { name: 'Yes, leave group' }).click();
  await expect(ines).toHaveURL('/groups');
  await expect(ines.getByRole('status')).toContainText('You left the group.');
  await expect(ines.getByRole('main')).not.toContainText(groupName);
  await expectHiddenFrom(ines, requestId);
  expect((await ines.goto(groupUrl))?.status()).toBe(404);
});

test('an invalid invite link shows a clear error', async ({ page }) => {
  const response = await page.goto('/join/zzzzzzzzzzzz');

  expect(response?.status()).toBe(404);
  await expect(page.getByRole('main')).toContainText('This invite link is not valid');
});

test('public groups: search part of the name and join with one click; private groups never appear', async ({ browser }) => {
  const marta = await logInAs(browser, 'marta@example.com');
  await marta.goto('/groups');
  await marta.getByRole('link', { name: 'Find public groups' }).click();
  await expect(marta.getByRole('main')).toContainText("Type part of a group's name to find it.");

  // a private group is never found
  await marta.getByLabel('Group name').fill('building');
  await marta.getByRole('button', { name: 'Search' }).click();
  await expect(marta.getByRole('main')).toContainText('No public group found for "building"');

  // part of the name, without the accent
  await marta.getByLabel('Group name').fill('leca');
  await marta.getByRole('button', { name: 'Search' }).click();
  const results = marta.getByRole('list', { name: 'Search results' });
  await expect(results).toContainText('Leça da Palmeira Parents');
  await results.getByRole('button', { name: 'Join Leça da Palmeira Parents' }).click();
  await expect(marta.getByRole('heading', { level: 1 })).toHaveText('Leça da Palmeira Parents');
  await expect(marta.locator('.member-list')).toContainText('Marta (you)');

  // leave again, so the next run (phone) starts the same
  await marta.getByRole('link', { name: 'Leave group' }).click();
  await marta.getByRole('button', { name: 'Yes, leave group' }).click();
  await expect(marta).toHaveURL('/groups');
});
