import { expect, test } from '@playwright/test';
import { axeViolations, MODES, openComponents } from './helpers.mjs';

const open = (page, options = {}) => openComponents(page, { path: '/progress', ...options });

test.describe('progress', () => {
  test('an action starts an operation: its answer makes the bar follow it until it is done', async ({ page }) => {
    expect(await open(page)).toEqual([]);
    const bar = page.locator('#job-bar');
    const status = page.locator('#job-status');
    await expect(status).toHaveText('Not started.');
    await expect(bar).toHaveAttribute('aria-describedby', 'job-status');
    // Every change, as the page sees it (a busy machine may pass a step between two looks).
    await page.evaluate(() => {
      window.progressSeen = [];
      document.getElementById('job').addEventListener('caelrik:progress', (event) => {
        window.progressSeen.push([event.detail.percent, event.detail.status, event.detail.state]);
      });
    });
    await page.getByRole('button', { name: 'Export the report' }).click();

    // Asked every second: a quarter at a time, with the server's status, then done.
    await expect(status).toHaveText('The report is ready.', { timeout: 15000 });
    expect(await page.evaluate(() => window.progressSeen)).toEqual([
      [25, 'Step 1 of 4', 'running'],
      [50, 'Step 2 of 4', 'running'],
      [75, 'Step 3 of 4', 'running'],
      [100, 'The report is ready.', 'done'],
    ]);
    await expect(bar).toHaveJSProperty('value', 100);
    await expect(page.locator('#job .caelrik-progress-value')).toHaveText('100%');
    await expect(page.locator('#job')).toHaveClass(/is-done/);
    await expect(page.getByRole('status').filter({ hasText: 'The report is ready.' })).toHaveCount(1);
  });

  test('Caelrik.trackProgress(): an endpoint that does not answer fails it after three tries, and it stops asking', async ({ page }) => {
    let asked = 0;
    page.on('request', (request) => {
      if (request.url().endsWith('/progress/broken')) {
        asked += 1;
      }
    });
    await open(page);
    await page.evaluate(() => window.Caelrik.trackProgress('broken', '/progress/broken', { refresh: 0.25 }));
    await expect(page.locator('#broken-status')).toHaveText('The progress could not be loaded.');
    await expect(page.locator('#broken')).toHaveClass(/is-failed/);
    const then = asked;
    await page.waitForTimeout(1000);
    expect(asked).toBe(then);
  });

  test('Caelrik.updateProgress() moves a circle and gives it a status', async ({ page }) => {
    await open(page);
    await page.evaluate(() => window.Caelrik.updateProgress('manual', { value: 30, status: '30 of 40 files' }));
    const dial = page.locator('#manual [role="progressbar"]');
    await expect(dial).toHaveAttribute('aria-valuenow', '30');
    await expect(dial).toHaveAttribute('aria-valuetext', '75%');
    await expect(dial).toHaveAccessibleDescription('30 of 40 files');
  });

  for (const mode of MODES) {
    test(`no axe-core violations, running and failed (${mode})`, async ({ page }) => {
      await open(page, { mode });
      await page.getByRole('button', { name: 'Export the report' }).click();
      await page.evaluate(() => window.Caelrik.trackProgress('broken', '/progress/broken', { refresh: 0.25 }));
      await expect(page.locator('#job-status')).toHaveText(/^(Step \d of 4|The report is ready\.)$/, { timeout: 10000 });
      await expect(page.locator('#broken')).toHaveClass(/is-failed/, { timeout: 10000 });
      expect(await axeViolations(page)).toEqual([]);
    });
  }
});
