import { expect, test } from '@playwright/test';
import { axeViolations, MODES, openComponents } from './helpers.mjs';

const open = (page, options = {}) => openComponents(page, { path: '/dashboard', ...options });

test.describe('dashboard', () => {
  test('stat tiles say their trend in words and name their sparkline', async ({ page }) => {
    const errors = await open(page);
    expect(errors).toEqual([]);
    const kpis = page.getByRole('list', { name: 'This month' });
    await expect(kpis.getByRole('listitem')).toHaveCount(4);
    await expect(page.locator('#kpi-churn .caelrik-stat-change')).toHaveText('Down 0.4 pts');
    await expect(page.locator('#kpi-churn .caelrik-stat-trend')).toHaveClass(/caelrik-stat-trend-good/);
    await expect(page.getByRole('img', { name: /^Revenue, last 7 values: from 8 to 16/ })).toBeVisible();
    // The label's link covers the tile.
    const link = page.getByRole('link', { name: 'Revenue' });
    const box = await page.locator('#kpi-revenue').boundingBox();
    const hit = await page.evaluate(({ x, y }) => document.elementFromPoint(x, y)?.closest('a')?.textContent, {
      x: box.x + box.width - 10,
      y: box.y + box.height - 10,
    });
    expect(hit).toBe('Revenue');
    await expect(link).toHaveAttribute('href', '/reports/revenue');
  });

  test('a stat tile\'s sparkline is drawn by ECharts, shows each value on hover and takes new values', async ({ page }) => {
    await open(page);
    const sparkline = page.locator('#kpi-revenue-sparkline');
    await expect(sparkline.locator('svg')).toBeVisible();
    const box = await sparkline.boundingBox();
    // As wide as the tile's body, above the label's link: hovering it shows the value.
    expect(box.width).toBeGreaterThan(150);
    await page.mouse.move(box.x + box.width - 4, box.y + box.height / 2);
    await expect(page.locator('body > div').filter({ hasText: 'Revenue: 16' })).toBeVisible();

    await page.evaluate(() => window.Caelrik.updateChart('kpi-revenue-sparkline', [5, 6, 30]));
    await expect(page.getByRole('img', { name: 'Revenue, last 3 values: from 5 to 30, lowest 5, highest 30.' })).toBeVisible();
  });

  test('the icon of a stat at the start or the end is a square beside its text, as high as it, centred', async ({ page }) => {
    await openComponents(page, { path: '/dashboard' });
    for (const [id, side] of [['kpi-orders', 'start'], ['kpi-tickets', 'end']]) {
      const box = await page.locator(`#${id} .caelrik-stat-icon-box`).boundingBox();
      const text = await page.locator(`#${id} .caelrik-stat-text`).boundingBox();
      expect(Math.abs(box.width - box.height)).toBeLessThan(1);
      expect(box.height).toBeLessThanOrEqual(Math.min(text.height, 80) + 1);
      expect(box.height).toBeGreaterThanOrEqual(Math.min(text.height, 80) - 1);
      expect(Math.abs((box.y + box.height / 2) - (text.y + text.height / 2))).toBeLessThan(1);
      expect(side === 'start' ? box.x + box.width <= text.x : box.x >= text.x + text.width).toBe(true);
    }
  });

  test('a tile without a visible title is still a named region, its Arrange button in its corner', async ({ page }) => {
    await openComponents(page, { path: '/dashboard' });
    const tile = page.getByRole('region', { name: 'Visits', exact: true });
    await expect(tile).toBeVisible();
    // No header: the stat starts at the top of the tile; the heading is for screen readers.
    await expect(tile.locator('.card-header')).toHaveCount(0);
    await expect(tile.getByRole('heading', { name: 'Visits', exact: true })).toHaveClass(/visually-hidden/);
    const handle = tile.getByRole('button', { name: 'Arrange Visits' });
    const box = await tile.boundingBox();
    const at = await handle.boundingBox();
    expect(at.y - box.y).toBeLessThan(16);
    expect(box.x + box.width - (at.x + at.width)).toBeLessThan(16);
    // The content leaves room for it: they do not overlap.
    const stat = await tile.locator('.caelrik-stat-label').boundingBox();
    expect(stat.x + stat.width <= at.x || stat.y >= at.y + at.height).toBe(true);
    // Its tools open under it, and still work.
    await handle.click();
    await expect(tile.getByRole('group', { name: 'Visits' })).toBeVisible();
  });

  test('a chart in a tile grows with it', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await open(page);
    const canvas = page.locator('#sales-chart svg').first();
    const before = (await canvas.boundingBox()).width;
    await page.getByRole('button', { name: 'Arrange Sales by month' }).click();
    await page.getByRole('group', { name: 'Sales by month' }).getByRole('button', { name: 'Wider' }).click();
    await expect(page.locator('#widgets-tile-sales')).toHaveAttribute('data-cols', '3');
    await expect.poll(async () => (await canvas.boundingBox()).width).toBeGreaterThan(before * 1.3);
    await expect(page.getByRole('table', { name: 'Latest orders' })).toBeVisible();
  });

  for (const mode of MODES) {
    test(`no axe-core violations (${mode})`, async ({ page }) => {
      await open(page, { mode });
      expect(await axeViolations(page)).toEqual([]);
    });
  }
});
