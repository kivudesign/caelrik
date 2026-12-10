import { expect, test } from '@playwright/test';
import { axeViolations, MODES, openComponents } from './helpers.mjs';

const open = (page, options = {}) => openComponents(page, { path: '/chart-periods', ...options });
const current = (page, id) => page.locator(`#${id} [data-caelrik-period][aria-current="true"]`);
const firstRow = (page, id) => page.locator(`#${id} .caelrik-chart__data tbody th`).first();

test.describe('chart periods', () => {
  test('with url(), a period loads the data in place, keeps the address and follows Back', async ({ page }) => {
    expect(await open(page)).toEqual([]);
    await expect(current(page, 'sales')).toHaveText('This week');
    await page.locator('#sales [data-caelrik-period="month"]').click();
    await expect(firstRow(page, 'sales')).toHaveText('Week 1');
    await expect(current(page, 'sales')).toHaveText('This month');
    expect(new URL(page.url()).searchParams.get('period')).toBe('month');
    await expect(page.locator('#sales [data-caelrik-chart-status]')).toHaveText('Sales: This month');

    await page.goBack();
    await expect(firstRow(page, 'sales')).toHaveText('Mon');
    await expect(current(page, 'sales')).toHaveText('This week');
  });

  test('with ajax(), the chart is updated from the page, with focus and the other chart kept', async ({ page }) => {
    await open(page);
    await page.locator('#sales [data-caelrik-period="year"]').click();
    await expect(firstRow(page, 'sales')).toHaveText('Jan');

    // Its periods are a dropdown: its button says the period chosen.
    const menu = page.locator('#visits .caelrik-chart__period-menu summary');
    await expect(menu).toHaveText('Period: This week');
    await menu.click();
    await page.locator('#visits [data-caelrik-period="month"]').click();
    await expect(current(page, 'visits')).toHaveText('This month');
    await expect(firstRow(page, 'visits')).toHaveText('Week 1');
    // The new chart starts, the focus is back on its closed dropdown, and it is said.
    await page.waitForFunction(() => typeof document.getElementById('visits').caelrik?.getOption === 'function');
    await expect(page.locator('#visits .caelrik-chart__period-menu summary')).toHaveText('Period: This month');
    await expect(page.locator('#visits .caelrik-chart__period-menu summary')).toBeFocused();
    await expect(page.locator('#caelrik-ajax-status')).toHaveText('Visits: This month');
    // The address keeps both choices; the other chart is untouched.
    const url = new URL(page.url());
    expect([url.searchParams.get('period'), url.searchParams.get('visits')]).toEqual(['year', 'month']);
    await expect(current(page, 'sales')).toHaveText('This year');

    await page.goBack();
    await expect(current(page, 'visits')).toHaveText('This week');
    await expect(current(page, 'sales')).toHaveText('This year');
  });

  test('Action::ajax() updates its target only', async ({ page }) => {
    await open(page);
    await page.getByRole('link', { name: 'Next step' }).click();
    await expect(page.locator('#step')).toHaveText('Step 2');
    await expect(page.locator('#caelrik-ajax-status')).toHaveText('Step 2');
    expect(new URL(page.url()).searchParams.get('step')).toBe('2');
    await expect(page.locator('h1')).toHaveText('Chart periods');
  });

  test('without JavaScript, a period opens the page with it', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto('/chart-periods');
    // The dropdown opens without JavaScript: it is a native disclosure.
    await page.locator('#visits .caelrik-chart__period-menu summary').click();
    await page.locator('#visits [data-caelrik-period="year"]').click();
    await expect(page.locator('#visits [aria-current="true"]')).toHaveText('This year');
    await expect(page.locator('#visits .caelrik-chart__data tbody th').first()).toHaveText('Jan');
    await context.close();
  });

  test('a dropdown of periods closes with Escape, its button keeping the focus', async ({ page }) => {
    await open(page);
    const summary = page.locator('#visits .caelrik-chart__period-menu summary');
    await summary.click();
    await expect(page.locator('#visits .caelrik-chart__period-list')).toBeVisible();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Escape');
    await expect(page.locator('#visits .caelrik-chart__period-list')).toBeHidden();
    await expect(summary).toBeFocused();
  });

  test('no axe-core violations with the dropdown open', async ({ page }) => {
    await open(page, { mode: 'dark' });
    await page.locator('#visits .caelrik-chart__period-menu summary').click();
    expect(await axeViolations(page)).toEqual([]);
  });

  for (const mode of MODES) {
    test(`no axe-core violations (${mode})`, async ({ page }) => {
      await open(page, { mode });
      expect(await axeViolations(page)).toEqual([]);
    });
  }
});
