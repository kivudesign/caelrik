import { expect, test } from '@playwright/test';

// Grid::export('print'): the print view of a table wider than the page.
test.describe('grid print view', () => {
  // Opens the print view of a grid, kept open: print() and close() do nothing.
  async function printView(page, context, grid) {
    await context.addInitScript(() => {
      window.print = () => {};
      window.close = () => {};
    });
    await page.goto('/grid-print');
    const [popup] = await Promise.all([
      page.waitForEvent('popup'),
      page.locator(`#${grid}_wrapper`).getByRole('button', { name: 'Print' }).click(),
    ]);
    await popup.waitForLoadState();
    await popup.emulateMedia({ media: 'print' });
    // Its width on paper: the page's width in millimetres, in CSS pixels.
    const width = async (mm) => popup.evaluate((value) => {
      const probe = document.createElement('div');
      probe.style.width = `${value}mm`;
      document.body.append(probe);
      const px = probe.getBoundingClientRect().width;
      probe.remove();
      return px;
    }, mm);
    return { popup, width };
  }

  test('a wide table is printed in landscape and scaled down to fit the page', async ({ page, context }) => {
    const { popup, width } = await printView(page, context, 'wide-orders');
    await expect.poll(() => popup.locator('#caelrik-print-fit').evaluate((style) => style.textContent))
      .toContain('size: landscape');
    await popup.setViewportSize({ width: Math.floor(await width(257)), height: 800 });
    const table = popup.locator('table');
    const { right, notes } = await table.evaluate((node) => ({
      right: node.getBoundingClientRect().right * (Number(node.style.zoom) || 1),
      notes: node.querySelector('thead th:last-child').textContent,
    }));
    expect(notes).toBe('Notes');
    expect(right).toBeLessThanOrEqual(await width(257) + 1);
    expect(Number(await table.evaluate((node) => node.style.zoom))).toBeLessThan(1);
  });

  test('a narrow table is printed as it is', async ({ page, context }) => {
    const { popup } = await printView(page, context, 'narrow-orders');
    await expect(popup.locator('table')).toBeVisible();
    await expect(popup.locator('#caelrik-print-fit')).toHaveCount(0);
    expect(await popup.locator('table').evaluate((node) => node.style.zoom)).toBe('');
  });
});
