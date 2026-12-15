import { expect, test } from '@playwright/test';
import { openComponents } from './helpers.mjs';

// Only the File Manager needs jQuery: a page with a grid, a chart and a form works without it.
test.describe('a page without jQuery', () => {
  test('its grid, chart and form start, with no error', async ({ page }) => {
    const errors = await openComponents(page, { path: '/no-jquery' });
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => typeof window.jQuery)).toBe('undefined');

    const grid = page.getByRole('table', { name: 'People' });
    await expect(grid.locator('tbody tr')).toHaveCount(3);
    await grid.getByRole('columnheader', { name: 'Name' }).click();
    // Sorted by name already: the click sorts it the other way.
    await expect(grid.locator('tbody tr').first()).toContainText('Linus');

    await expect(page.getByRole('img', { name: 'Orders', exact: true }).locator('svg').first()).toBeVisible();

    // The searchable select runs on Tom Select.
    await expect(page.locator('#contact-city + .ts-wrapper')).toBeVisible();
  });

  test('its form checks its fields before it is sent', async ({ page }) => {
    await openComponents(page, { path: '/no-jquery' });
    await page.getByRole('button', { name: 'Send' }).click();
    const name = page.getByRole('textbox', { name: 'Name' });
    await expect(name).toHaveAttribute('aria-invalid', 'true');
    await expect(name).toBeFocused();
    await expect(page.locator('.caelrik-field-error').first()).toHaveText('This field is required.');

    await name.fill('Ada');
    await page.getByRole('textbox', { name: 'Email' }).fill('ada@example.com');
    const sent = page.waitForRequest((request) => request.method() === 'POST' && request.url().includes('/no-jquery'));
    await page.getByRole('button', { name: 'Send' }).click();
    await sent;
  });
});
