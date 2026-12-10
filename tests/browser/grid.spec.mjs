import { expect, test } from '@playwright/test';
import { axeViolations, MODES, openComponents } from './helpers.mjs';

test.describe('grid', () => {
  test('a server-side grid shows the values of its endpoint as text', async ({ page }) => {
    // An endpoint answering with markup in a value, as a name a user typed could hold.
    await page.route('**/staff/data?*', (route) => {
      const draw = Number(new URL(route.request().url()).searchParams.get('draw') ?? 1);
      route.fulfill({
        contentType: 'application/json',
        body: JSON.stringify({
          data: [{ name: '<img src=x onerror="window.injected=1">Eve & co', role: 'user', active: true, joined: '2026-01-02' }],
          meta: { page: 1, perPage: 5, total: 1, filtered: 1, draw },
        }),
      });
    });
    await openComponents(page);
    const row = page.locator('#staff tbody tr').first();
    await expect(row.locator('td').nth(1)).toHaveText('<img src=x onerror="window.injected=1">Eve & co');
    await expect(row.locator('td img')).toHaveCount(0);
    // A yes/no value reads as PHP writes it.
    await expect(row.locator('td').nth(3)).toHaveText('Yes');
    expect(await page.evaluate(() => window.injected)).toBeUndefined();
  });
});

test.describe('grid formatted columns', () => {
  for (const id of ['local-orders', 'remote-orders']) {
    test(`${id}: a formatted cell shows what PHP wrote, and sorting uses the value`, async ({ page }) => {
      const errors = await openComponents(page, { path: '/grid-format' });
      expect(errors).toEqual([]);
      const grid = page.locator(`#${id}`);
      const first = grid.locator('tbody tr').first();
      await expect(first.locator('.badge.text-bg-success')).toHaveText('Paid');
      const link = first.getByRole('link', { name: 'Ada <Lovelace>' });
      await expect(link).toHaveAttribute('href', '/customers/7');
      // Sorted by status: open before paid.
      await grid.getByRole('columnheader', { name: /Status/ }).click();
      await expect(grid.locator('tbody tr').first().locator('.badge')).toHaveText('Open');
    });
  }

  for (const mode of MODES) {
    test(`no axe-core violations (${mode})`, async ({ page }) => {
      await openComponents(page, { path: '/grid-format', mode });
      await expect(page.locator('#remote-orders .badge').first()).toBeVisible();
      expect(await axeViolations(page)).toEqual([]);
    });
  }
});
