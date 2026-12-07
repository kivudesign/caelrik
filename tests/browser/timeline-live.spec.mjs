import { expect, test } from '@playwright/test';
import { axeViolations, MODES, openComponents } from './helpers.mjs';

const open = (page, options = {}) => openComponents(page, { path: '/timeline-live', ...options });
const titles = (page, id) => page.locator(`#${id} .caelrik-timeline-title`).allTextContents();

test.describe('live timeline', () => {
  test('an action places an order: its answer shows the first step, then the timeline follows it until delivered', async ({ page }) => {
    expect(await open(page)).toEqual([]);
    const order = page.locator('#order');
    // Icons in the markers, hidden from screen readers.
    await expect(order.locator('.caelrik-timeline-marker.has-icon svg')).toHaveCount(3);
    await expect(order.locator('.caelrik-timeline-marker').first()).toHaveAttribute('aria-hidden', 'true');
    await page.evaluate(() => {
      window.timelineSeen = [];
      document.getElementById('order').addEventListener('caelrik:timeline', (event) => {
        window.timelineSeen.push(event.detail.current?.dataset.key ?? null);
      });
    });
    await page.getByRole('button', { name: 'Place the order' }).click();

    await expect(order.locator('[aria-current="step"]')).toHaveAttribute('data-key', 'delivered', { timeout: 15000 });
    expect(await page.evaluate(() => window.timelineSeen)).toEqual(['ordered', 'shipped', 'delivered']);
    expect(await titles(page, 'order')).toEqual(['Ordered', 'Shipped', 'Delivered']);
    await expect(order.locator('[data-key="shipped"] time')).toHaveAttribute('datetime', '2026-11-02T09:00:00+00:00');
    await expect(order.locator('[data-key="shipped"] time')).toHaveText('Nov 2, 2026');
    // The server's text stays text.
    await expect(order.locator('[data-key="shipped"] .caelrik-timeline-content')).toHaveText('Tracking number <TR-1042>.');
    await expect(order.locator('[data-key="delivered"] .caelrik-timeline-marker')).toHaveClass(/caelrik-timeline-marker-primary/);
    await expect(order.locator('.caelrik-timeline-marker.has-icon svg')).toHaveCount(3);
    await expect(page.locator('#order-status')).toHaveText('Now: Delivered');
    await expect(page.locator('#order-status')).toHaveRole('status');
  });

  test('Caelrik.updateTimeline(): new events on top, the oldest go past the limit, and they are said', async ({ page }) => {
    await open(page);
    await page.evaluate(() => window.Caelrik.updateTimeline('activity', {
      events: [{ key: 'a2', title: 'Ada edited the report' }, { key: 'a3', title: 'Ben commented', marker: 'B' }],
    }));
    await expect(page.locator('#activity-status')).toHaveText('New: Ada edited the report New: Ben commented');
    expect(await titles(page, 'activity')).toEqual(['Ben commented', 'Ada edited the report', 'Ada signed in']);
    await page.evaluate(() => window.Caelrik.updateTimeline('activity', { title: 'Cy joined', key: 'a4' }));
    await expect(page.locator('#activity .caelrik-timeline-event')).toHaveCount(3);
    expect(await titles(page, 'activity')).toEqual(['Cy joined', 'Ben commented', 'Ada edited the report']);
  });

  test('Caelrik.trackTimeline(): an endpoint that does not answer shows a notice, and Try again asks again', async ({ page }) => {
    let asked = 0;
    page.on('request', (request) => {
      if (request.url().endsWith('/timeline-live/broken')) {
        asked += 1;
      }
    });
    await open(page);
    await page.evaluate(() => window.Caelrik.trackTimeline('activity', '/timeline-live/broken', { refresh: 1 }));
    const notice = page.locator('.caelrik-timeline-lost');
    await expect(notice).toContainText('The timeline could not be updated.', { timeout: 10000 });
    expect(asked).toBe(3);
    await page.waitForTimeout(1500);
    expect(asked).toBe(3);
    await notice.getByRole('button', { name: 'Try again' }).click();
    await expect(page.locator('#activity')).toBeFocused();
    await expect.poll(() => asked).toBeGreaterThan(3);
  });

  for (const mode of MODES) {
    test(`no axe-core violations, followed and lost (${mode})`, async ({ page }) => {
      await open(page, { mode });
      await page.getByRole('button', { name: 'Place the order' }).click();
      await expect(page.locator('#order [aria-current="step"]')).toHaveAttribute('data-key', 'delivered', { timeout: 15000 });
      await page.evaluate(() => window.Caelrik.trackTimeline('activity', '/timeline-live/broken', { refresh: 1 }));
      await expect(page.locator('.caelrik-timeline-lost')).toBeVisible({ timeout: 10000 });
      expect(await axeViolations(page)).toEqual([]);
    });
  }
});
