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

test.describe('grid endpoint failures', () => {
  const failures = [
    ['answers an error page', (route) => route.fulfill({ status: 404, contentType: 'text/html', body: '<h1>Not Found</h1>' }),
      /grid #staff: \/staff\/data answered 404: no route answers this URL/],
    ['answers HTML, not JSON', (route) => route.fulfill({ status: 200, contentType: 'text/html', body: '<form>Sign in</form>' }),
      /answered 200 with text\/html, not JSON/],
    ['answers JSON of another shape', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: '{"rows": []}' }),
      /answered JSON without a "data" list: answer it with json_encode\(\$grid->respond/],
    ['cannot be reached', (route) => route.abort('connectionrefused'), /could not be reached/],
  ];
  for (const [name, answer, message] of failures) {
    test(`when its endpoint ${name}, the table says so, the console says why, and Try again asks again`, async ({ page }) => {
      const dialogs = [];
      page.on('dialog', (dialog) => { dialogs.push(dialog.message()); dialog.dismiss(); });
      let failing = true;
      await page.route('**/staff/data?*', (route) => {
        if (failing) {
          return answer(route);
        }
        const draw = Number(new URL(route.request().url()).searchParams.get('draw') ?? 1);
        return route.fulfill({
          contentType: 'application/json',
          body: JSON.stringify({ data: [{ name: 'Ada', role: 'admin', active: true, joined: '2026-01-02' }], meta: { page: 1, perPage: 5, total: 1, filtered: 1, draw } }),
        });
      });
      const errors = await openComponents(page);
      const grid = page.locator('#staff');
      const alert = grid.getByRole('alert');
      await expect(alert).toContainText('The rows could not be loaded.');
      expect(dialogs).toEqual([]);
      await expect.poll(() => errors.some((error) => message.test(error))).toBe(true);
      // One message in the console, not DataTables' warning.
      expect(errors.filter((error) => error.includes('DataTables'))).toEqual([]);

      failing = false;
      await alert.getByRole('button', { name: 'Try again' }).click();
      await expect(grid.locator('tbody tr').first()).toContainText('Ada');
      await expect(grid).toBeFocused();
    });
  }
});

test('an answer that comes while a newer request waits is left out, not taken for a failure', async ({ page }) => {
  const answer = (route, names) => {
    const draw = Number(new URL(route.request().url()).searchParams.get('draw') ?? 1);
    return route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        data: names.map((name) => ({ name, role: 'admin', active: true, joined: '2026-01-02' })),
        meta: { page: 1, perPage: 5, total: names.length, filtered: names.length, draw },
      }),
    });
  };
  // The two filters' requests wait, to be answered in the order the test chooses.
  const held = [];
  await page.route('**/staff/data?*', (route) => {
    if (decodeURIComponent(route.request().url()).includes('filter[')) {
      held.push(route);
      return undefined;
    }
    return answer(route, ['Ada Lovelace', 'Grace Hopper', 'Alan Turing']);
  });
  const errors = await openComponents(page);
  const bar = page.getByRole('search', { name: 'Filters' });
  const names = page.locator('#staff tbody td:nth-child(2)');

  await bar.getByLabel('Active').selectOption('1');
  await expect.poll(() => held.length).toBe(1);
  await bar.getByLabel('Role').selectOption('admin');
  await expect.poll(() => held.length).toBe(2);

  // The older answer comes first, while the newer request waits: left out.
  await answer(held[0], ['Ada Lovelace', 'Grace Hopper']);
  await page.waitForTimeout(200);
  await answer(held[1], ['Ada Lovelace']);
  await expect(names).toHaveText(['Ada Lovelace']);
  await page.waitForTimeout(300);
  await expect(names).toHaveText(['Ada Lovelace']);
  await expect(page.locator('#staff').getByRole('alert')).toHaveCount(0);
  expect(errors).toEqual([]);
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

test.describe('refreshes()', () => {
  test('an action outside a grid and a gauge makes them load their data again once it succeeds', async ({ page }) => {
    const names = ['Ada'];
    const asked = { items: 0, gauge: 0 };
    await page.route('**/refresh/items?*', (route) => {
      asked.items += 1;
      const draw = Number(new URL(route.request().url()).searchParams.get('draw') ?? 1);
      return route.fulfill({
        contentType: 'application/json',
        body: JSON.stringify({ data: names.map((name) => ({ name })), meta: { page: 1, perPage: 10, total: names.length, filtered: names.length, draw } }),
      });
    });
    await page.route('**/refresh/gauge', (route) => {
      asked.gauge += 1;
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ value: 40 + asked.gauge }) });
    });
    await page.route('**/refresh/chart', (route) => route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({ data: { labels: ['A'], datasets: [{ label: 'Count', data: [1] }] } }),
    }));
    await page.route('**/refresh/add', (route) => {
      names.push('Grace');
      return route.fulfill({ contentType: 'application/json', body: '{"message": "Grace was added."}' });
    });
    const errors = await openComponents(page, { path: '/refresh' });
    expect(errors).toEqual([]);
    const rows = page.locator('#items tbody tr');
    await expect(rows).toHaveCount(1);
    await expect.poll(() => asked.gauge).toBe(1);

    await page.getByRole('button', { name: 'Add an item' }).click();
    await expect(rows).toHaveCount(2);
    await expect(rows.nth(1)).toHaveText('Grace');
    await expect.poll(() => asked.gauge).toBe(2);
    await expect(page.locator('#load [role="meter"]')).toHaveAttribute('aria-valuenow', '42');

    // From a script too.
    await page.evaluate(() => window.Caelrik.refresh('load'));
    await expect.poll(() => asked.gauge).toBe(3);
  });
});

test.describe('chart and gauge endpoint failures', () => {
  test('a chart and a gauge whose endpoint fails say so, and Try again asks again', async ({ page }) => {
    let failing = true;
    const answer = (body) => (route) => (failing
      ? route.fulfill({ status: 500, contentType: 'text/html', body: '<h1>Error</h1>' })
      : route.fulfill({ contentType: 'application/json', body: JSON.stringify(body) }));
    await page.route('**/refresh/items?*', (route) => route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({ data: [], meta: { page: 1, perPage: 10, total: 0, filtered: 0, draw: 1 } }),
    }));
    await page.route('**/refresh/gauge', answer({ value: 64 }));
    await page.route('**/refresh/chart', answer({ data: { labels: ['A', 'B'], datasets: [{ label: 'Count', data: [3, 5] }] } }));
    const errors = await openComponents(page, { path: '/refresh' });
    expect(errors.filter((error) => error.includes('Caelrik: chart #counts') || error.includes('Caelrik: gauge #load'))).toHaveLength(2);

    const chart = page.locator('#counts').getByRole('alert');
    const gauge = page.locator('#load').getByRole('alert');
    await expect(chart).toHaveText('No counts for now. Ask again');
    await expect(gauge).toHaveText('The value could not be updated. Try again');
    // The gauge keeps what it showed: its value from the page.
    await expect(page.locator('#load [role="meter"]')).toHaveAttribute('aria-valuenow', '10');

    failing = false;
    await chart.getByRole('button', { name: 'Ask again' }).click();
    await expect(chart).toHaveCount(0);
    await expect(page.locator('#counts')).toBeFocused();
    await gauge.getByRole('button', { name: 'Try again' }).click();
    await expect(gauge).toHaveCount(0);
    await expect(page.locator('#load [role="meter"]')).toHaveAttribute('aria-valuenow', '64');
    expect(await axeViolations(page, { include: '#counts' })).toEqual([]);
  });
});
