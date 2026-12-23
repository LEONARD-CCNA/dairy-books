const { test, expect } = require('@playwright/test');

const signIn = async (page, who) => {
  await page.goto('/login');
  await page.getByLabel('Email').fill(`${who}@example.com`);
  await page.getByLabel('Password').fill('demo-password');
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('heading', { name: 'Overview' })).toBeVisible();
};
const shot = (page, name) => page.screenshot({ path: `shots/${name}.png` });

test('a clerk records milk and the overview shows what is about to expire', async ({ page }) => {
  await signIn(page, 'clerk');
  await expect(page.getByText('Stock to use or lose')).toBeVisible();
  await shot(page, 'overview');
  await page.getByRole('link', { name: 'Milk', exact: true }).click();
  const form = page.locator('form', { hasText: 'Record a delivery' });
  await form.getByLabel('Litres').fill('42.5');
  await form.getByRole('button', { name: 'Record' }).click();
  await expect(page.getByRole('status')).toHaveText('Delivery recorded.');
  await expect(page.getByRole('cell', { name: '42.5' })).toBeVisible();
});

test('a payment run needs a second person', async ({ page }) => {
  await signIn(page, 'accountant');
  await page.getByRole('link', { name: 'Farmer payments' }).click();
  await page.getByRole('link', { name: 'Run 3' }).click();
  await expect(page.getByRole('button', { name: 'Approve' })).toHaveCount(0);
  await page.getByRole('button', { name: 'Sign out' }).click();
  await signIn(page, 'manager');
  await page.goto('/payments/3');
  await page.getByRole('button', { name: 'Approve' }).click();
  await expect(page.getByRole('status')).toContainText('Approved');
  await page.getByRole('button', { name: 'Sign out' }).click();
  await signIn(page, 'accountant');
  await page.goto('/payments/3');
  await shot(page, 'payment-run');
  const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Download the payment file' }).click()]);
  expect(file.suggestedFilename()).toBe('farmer-payments-3.csv');
  await page.getByRole('button', { name: 'Record as paid' }).click();
  await expect(page.getByRole('status')).toHaveText('Recorded as paid.');
});

test('an invoice is saved, and the reports open', async ({ page }) => {
  await signIn(page, 'accountant');
  await page.getByRole('link', { name: 'Sales' }).click();
  await page.getByLabel('Quantity of Fresh milk 500ml').fill('20');
  await page.getByLabel('Price of Fresh milk 500ml').fill('60');
  await page.getByRole('button', { name: 'Save invoice' }).click();
  await expect(page.getByRole('status')).toHaveText('Invoice saved.');
  await shot(page, 'sales');
  await page.getByRole('link', { name: 'Reports' }).click();
  await expect(page.getByRole('heading', { name: 'Balance sheet' })).toBeVisible();
  await shot(page, 'reports');
});

test('pages fit a phone', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page, 'clerk');
  for (const path of ['/', '/milk', '/sales', '/stock']) {
    await page.goto(path);
    const extra = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    expect(extra, path).toBeLessThanOrEqual(0);
  }
});
