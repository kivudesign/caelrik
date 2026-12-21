import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { settled } from '../browser/helpers.mjs';
import {
  demoNames, examplePages, sitePages, WCAG_TAGS,
} from './helpers.mjs';

// The built documentation site: npm run docs:build && npm run test:site.
const pages = sitePages();
const demos = demoNames();

// The tests are declared at the end of this file, in a spread order (see spread()): CI runs
// them in parts (Playwright's --shard), and each part takes the next tests in that order.
const tests = [];
const later = (declare) => tests.push(declare);

// The map demo's OpenStreetMap tiles are answered with a local picture: no network in tests.
const tile = readFileSync(new URL('../browser/map-tile.svg', import.meta.url));
const localTiles = (page) => page.route('https://tile.openstreetmap.org/**', (route) => route.fulfill({
  contentType: 'image/svg+xml',
  body: tile,
}));

async function setMode(page, mode) {
  await page.addInitScript((dark) => {
    window.localStorage.setItem('vitepress-theme-appearance', dark ? 'dark' : 'light');
  }, mode === 'dark');
}

async function axeViolations(page, build = (axe) => axe) {
  const results = await build(new AxeBuilder({ page }).withTags(WCAG_TAGS)).analyze();
  return results.violations.flatMap((violation) => violation.nodes.map(
    (node) => `${violation.id}: ${node.target.join(' ')} (${node.failureSummary?.split('\n').slice(1).join(' ').trim()})`,
  ));
}

for (const mode of ['light', 'dark']) {
  for (const path of pages) {
    later(() => test.describe(`pages, ${mode} mode`, () => {
      test.beforeEach(async ({ page }) => setMode(page, mode));

      test(`/${path} has no axe-core violations`, async ({ page }) => {
        // The API reference lists every class: axe takes most of a minute on it, more when
        // the other workers load the machine.
        test.slow(path.startsWith('reference/'), 'a long page');
        await page.goto(path);
        await expect(page.locator('.VPContent')).toBeVisible();
        // VitePress names the appearance switch once the page is hydrated: on a long page,
        // axe could otherwise run first and find a button without a name.
        await expect(page.locator('.VPNavBarAppearance .VPSwitchAppearance')).toHaveAttribute('title', /\S/);
        // Demos are checked on their own pages below, in both modes.
        expect(await axeViolations(page, (axe) => axe.exclude('.caelrik-demo iframe'))).toEqual([]);
      });
    }));
  }
}

// Each demo alone (demos/, in the documentation's frames), and each page of the example app
// (example/: the plain PHP example as static pages, opened from the documentation).
const demoPages = [
  ...demos.map((name) => ({ label: `demo ${name}`, path: `demos/${name}.html` })),
  ...examplePages().map((name) => ({ label: `example app ${name}`, path: `example/${name}.html` })),
];

for (const { label, path } of demoPages) {
  for (const mode of ['light', 'dark']) {
    later(() => test(`${label} (${mode}) starts with no errors or axe-core violations`, async ({ page }) => {
      const errors = [];
      page.on('pageerror', (error) => errors.push(error.message));
      page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));
      // The Scheduler demo shows November 2026: a fixed date keeps its tinted today
      // cell in view, so the result does not depend on the day the tests run.
      await page.clock.setFixedTime(new Date('2026-11-11T10:00:00Z'));
      await page.addInitScript(() => {
        window.caelrikReady = 0;
        document.addEventListener('caelrik:ready', () => {
          window.caelrikReady += 1;
        });
      });

      await localTiles(page);
      await page.goto(`${path}?mode=${mode}`);
      await page.waitForFunction(() => window.caelrikReady === document.querySelectorAll('[data-caelrik]').length, null, { timeout: 30_000 });
      await settled(page);

      expect(errors).toEqual([]);
      expect(await page.evaluate(() => document.documentElement.dataset.bsTheme)).toBe(mode);
      // The example app's layout and the demo in it have ids of their own.
      expect(await page.evaluate(() => {
        const seen = {};
        document.querySelectorAll('[id]').forEach((element) => { seen[element.id] = (seen[element.id] ?? 0) + 1; });
        return Object.keys(seen).filter((id) => seen[id] > 1);
      })).toEqual([]);
      // The whole page: a layout demo (AdminLayout) has its app bar and sidebar outside <main>.
      expect(await axeViolations(page, (axe) => axe.include('body'))).toEqual([]);
    }));
  }
}

// The links of every page, read from the pages' HTML as the server sends it (no browser: the
// navigation, sidebar, content and footer are all in it), and checked the same way.
const entities = { amp: '&', quot: '"', '#39': "'", lt: '<', gt: '>' };
const decode = (text) => text.replace(/&(amp|quot|#39|lt|gt);/g, (match, name) => entities[name]);

later(() => test('internal links and anchors lead somewhere', async ({ request }) => {
  const targets = new Map();
  for (const path of pages) {
    const response = await request.get(path);
    expect(response.ok(), `/${path}: HTTP ${response.status()}`).toBe(true);
    const from = new URL(response.url());
    const html = await response.text();
    for (const [, href] of html.matchAll(/<a\s(?:[^>]*?\s)?href="([^"]*)"/g)) {
      const url = new URL(decode(href), from);
      if (url.origin === from.origin && !targets.has(url.href)) {
        targets.set(url.href, `/${path}`);
      }
    }
  }

  const broken = [];
  const anchors = new Map();
  for (const [href, from] of targets) {
    const url = new URL(href);
    url.hash = '';
    if (!anchors.has(url.href)) {
      const response = await request.get(url.href);
      if (!response.ok()) {
        broken.push(`${href} (from ${from}): HTTP ${response.status()}`);
        anchors.set(url.href, null);
        continue;
      }
      const html = await response.text();
      anchors.set(url.href, new Set([...html.matchAll(/\sid="([^"]+)"/g)].map((match) => match[1])));
    }
    const hash = decodeURIComponent(new URL(href).hash.slice(1));
    const ids = anchors.get(url.href);
    if (hash && ids && !ids.has(hash)) {
      broken.push(`${href} (from ${from}): no #${hash}`);
    }
  }
  expect(broken).toEqual([]);
  expect(targets.size).toBeGreaterThan(50);
}));

later(() => test.describe('keyboard', () => {
  test('the skip link moves focus to the content', async ({ page }) => {
    await page.goto('guide/getting-started');
    await page.keyboard.press('Tab');
    const skip = page.getByRole('link', { name: 'Skip to content' });
    await expect(skip).toBeFocused();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Tab');
    expect(await page.evaluate(() => document.activeElement.closest('#VPContent, .VPContent') !== null)).toBe(true);
  });

  test('search opens from the keyboard and finds a component', async ({ page }) => {
    await page.goto('');
    await expect(page.locator('.DocSearch-Button')).toBeVisible();
    await page.keyboard.press('Control+k'); // lowercase: VitePress listens for "k"
    const input = page.getByRole('searchbox').or(page.getByPlaceholder(/search/i)).first();
    await expect(input).toBeFocused();
    await page.keyboard.type('scheduler');
    // The search index is loaded on first use.
    await expect(page.locator('.VPLocalSearchBox .result').first()).toBeVisible({ timeout: 15000 });
    await page.keyboard.press('Escape');
    await expect(page.locator('.VPLocalSearchBox')).toHaveCount(0);
  });

  test('a demo follows the site in light mode, without a look picker', async ({ page }) => {
    await page.goto('components/tabs');
    // Exactly "Look": the Looks heading's permalink is labelled "Permalink to 'Looks'".
    await expect(page.getByLabel('Look', { exact: true })).toHaveCount(0);
    // The page's first demo (the others show each look).
    const demo = page.locator('.caelrik-demo iframe').first();
    await expect(demo).toHaveAttribute('src', /tabs\.html\?mode=(light|dark)$/);
    await expect(demo).toHaveAttribute('title', 'Demo: Tabs');
  });
}));

later(() => test('the Admin layout demo stops growing, and the page below it stays in reach', async ({ page }) => {
  await page.goto('components/admin-layout');
  const frame = page.locator('.caelrik-demo iframe');
  await frame.scrollIntoViewIfNeeded();
  await expect(page.frameLocator('.caelrik-demo iframe').locator('.caelrik-admin')).toBeVisible();
  // The layout is as tall as the window (min-height: 100vh): with anything around it, its
  // page would be taller than the frame, the frame would grow with it, and so on forever.
  const height = async () => (await frame.boundingBox()).height;
  const before = await height();
  await page.waitForTimeout(1500);
  expect(await height()).toBe(before);
  expect(before).toBeLessThan(1000);
  const last = page.getByRole('heading', { name: 'Accessibility', level: 2 });
  await last.scrollIntoViewIfNeeded();
  await expect(last).toBeInViewport();
}));

// The icons of the Icons guide: every Bootstrap icon, found by name or by tag, and chosen.
for (const mode of ['light', 'dark']) {
  later(() => test(`the icon list finds and chooses icons (${mode})`, async ({ page, context }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await setMode(page, mode);
    await page.goto('guide/icons');
    const list = page.locator('.caelrik-icons');
    const status = list.getByRole('status');
    // The list (about 1 MB, every icon's shapes) is loaded with the page; the preview server
    // sends it uncompressed.
    await expect(status).toHaveText(/^\d{4} icons$/, { timeout: 20_000 });
    // A tag finds an icon its name does not say: "delete" finds trash3.
    await list.getByRole('searchbox', { name: 'Find an icon' }).fill('delete');
    await expect(list.getByRole('button', { name: 'trash3', exact: true })).toBeVisible();
    await list.getByRole('combobox', { name: 'Category' }).selectOption('UI & Keyboard');
    await list.getByRole('button', { name: 'trash3', exact: true }).click();
    await expect(status).toContainText('trash3 copied.');
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe('trash3');
    await expect(list.locator('.caelrik-icons__chosen')).toContainText("Icon::make('trash3')");
    await expect(list.getByRole('button', { name: 'trash3', exact: true })).toHaveAttribute('aria-pressed', 'true');
    // The icons found are drawn (their shapes fill most of the 16 x 16 box), without a list's
    // bullet; the chosen one too.
    for (const svg of [list.locator('.caelrik-icons__list svg').first(), list.locator('.caelrik-icons__chosen svg')]) {
      expect(await svg.evaluate((element) => element.getBBox().width)).toBeGreaterThan(8);
    }
    expect(await list.locator('.caelrik-icons__list li').first().evaluate((item) => getComputedStyle(item).listStyleType)).toBe('none');
    expect(await axeViolations(page, (axe) => axe.include('.caelrik-icons'))).toEqual([]);
  }));
}

// The example app: the plain PHP example's pages as static pages. A demo's "Open it in the
// example app" link opens its page; what the pages load is answered (answers.json), and a
// change says that nothing is saved.
later(() => test('the example app shows the plain PHP example, without a server', async ({ page }) => {
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));

  await page.goto('components/taskboard');
  const open = page.locator('.caelrik-demo__bar a').first();
  await expect(open).toHaveAttribute('href', /\/example\/task-board\.html\?mode=light$/);
  await page.goto(await open.getAttribute('href'));
  await expect(page.getByRole('heading', { name: 'Task board', level: 1 })).toBeVisible();
  await expect(page.getByRole('note')).toContainText('nothing is saved');

  // A new card is refused, in its form: there is no server.
  const board = page.locator('#board');
  await board.getByRole('button', { name: 'Add a card to To do' }).click();
  const form = page.getByRole('dialog', { name: 'Add a card to To do' });
  await form.getByLabel('Title').fill('Not saved');
  await form.getByRole('button', { name: 'Add a card' }).click();
  await expect(form.locator('[data-caelrik-board-error]')).toContainText('no server, so nothing is saved');
  await expect(board.locator('.caelrik-board-card').filter({ hasText: 'Not saved' })).toHaveCount(0);

  // The grid's rows come from answers.json, searched and paged as the endpoint does; the
  // links between pages keep the mode.
  const grid = page.locator('a[href^="grid.html"]').first();
  await expect(grid).toHaveAttribute('href', 'grid.html?mode=light');
  await page.goto(`example/${await grid.getAttribute('href')}`);
  await expect(page.locator('.dt-info')).toContainText('of 250 entries');
  await page.getByRole('searchbox').first().fill('Paris');
  await expect(page.locator('.dt-info')).toContainText('filtered from 250 total entries');
  expect(errors).toEqual([]);
}));

// A live timeline without a server: the order is a timer in the browser (demo-runtime.js),
// whose steps, with their icons, come from the example (answers.json).
later(() => test('the live timeline follows the order, in its demo and in the example app', async ({ page }) => {
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));

  for (const path of ['demos/timeline-live.html', 'example/timeline.html']) {
    await page.goto(path);
    const timeline = page.locator('#order-timeline');
    await expect(timeline.locator('.caelrik-timeline-marker.has-icon svg')).toHaveCount(5);
    await page.getByRole('button', { name: 'Place the order' }).click();
    await expect(timeline.locator('[aria-current="step"]')).toHaveAttribute('data-key', 'packed', { timeout: 10000 });
    await expect(timeline.locator('[data-key="ordered"] time')).toHaveText(/^\d\d:\d\d:\d\d$/);
    await expect(timeline.locator('.caelrik-timeline-marker.has-icon svg')).toHaveCount(5);
    await expect(page.locator('#order-timeline-status')).toHaveText('Now: Packed');
  }
  expect(errors).toEqual([]);
}));

// Spread order: the tests above, declared in a mixed order rather than one kind after the
// other. --shard gives each part the same number of tests, in order: declared one kind after
// the other, the first part got every documentation page (the slow ones, axe-core on long
// pages), the others the quicker demos. Taking each test at the golden ratio's step around
// the list mixes every run of tests evenly over the whole order, whatever the number of parts;
// the order stays the same from one run to the next.
function spread(list) {
  const step = (Math.sqrt(5) - 1) / 2;
  return list
    .map((item, index) => ({ item, key: (index * step) % 1 }))
    .sort((a, b) => a.key - b.key)
    .map(({ item }) => item);
}

for (const declare of spread(tests)) {
  declare();
}
