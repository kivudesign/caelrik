import { expect, test } from '@playwright/test';
import { openComponents } from './helpers.mjs';

// Large libraries load only on the pages that use them.
test.describe('scripts loaded on demand', () => {
  const inputmask = (url) => /\/chunks\/inputmask-[\w-]+\.js$/.test(url);

  test('a masked field loads Inputmask and formats what is typed', async ({ page }) => {
    const loaded = [];
    page.on('request', (request) => loaded.push(request.url()));
    const errors = await openComponents(page);
    expect(errors).toEqual([]);

    const phone = page.locator('#signup [name="phone"]');
    await phone.click();
    await phone.pressSequentially('5551234567');
    await expect(phone).toHaveValue('(555) 123-4567');
    expect(loaded.some(inputmask)).toBe(true);
  });

  test('a form without a masked field does not load Inputmask', async ({ page }) => {
    const loaded = [];
    page.on('request', (request) => loaded.push(request.url()));
    const errors = await openComponents(page, { path: '/no-jquery' });
    expect(errors).toEqual([]);

    // The form is set up: it checks its fields.
    await page.getByRole('button', { name: 'Send' }).click();
    await expect(page.getByRole('textbox', { name: 'Name' })).toHaveAttribute('aria-invalid', 'true');
    expect(loaded.filter(inputmask)).toEqual([]);
  });
});
