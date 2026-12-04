import { expect, test } from '@playwright/test';
import { axeViolations, MODES, openComponents } from './helpers.mjs';

const open = (page, options = {}) => openComponents(page, { path: '/orgchart', ...options });

test.describe('org chart', () => {
  test('people in nested lists, named by the chart', async ({ page }) => {
    const errors = await open(page);
    expect(errors).toEqual([]);
    await expect(page.getByRole('region', { name: 'Company' })).toBeVisible();
    const tree = page.getByRole('list', { name: 'Company' });
    await expect(tree.getByRole('listitem')).toHaveCount(8);
    // Grace's team: a list of 3 inside her item.
    const grace = tree.getByRole('listitem').filter({ hasText: 'Grace Hopper' }).first();
    await expect(grace.getByRole('list').first().locator(':scope > li')).toHaveCount(3);
  });

  test('a team hangs under its manager, its members side by side', async ({ page }) => {
    await open(page);
    const box = (name) => page.locator('#company .caelrik-orgchart-node', { hasText: name }).boundingBox();
    const grace = await box('Grace Hopper');
    const ada = await box('Ada Lovelace');
    const katherine = await box('Katherine Johnson');
    expect(ada.y).toBeGreaterThan(grace.y + grace.height);
    expect(Math.round(ada.y)).toBe(Math.round(katherine.y));
    expect(ada.x + ada.width).toBeLessThan(katherine.x);
  });

  test('a manager\'s button hides and shows their team from the keyboard', async ({ page }) => {
    await open(page);
    const button = page.getByRole('button', { name: "Ada Lovelace's team, 3 people" }).first();
    await expect(button).toHaveAttribute('aria-expanded', 'true');
    await button.focus();
    await page.keyboard.press('Enter');
    await expect(button).toHaveAttribute('aria-expanded', 'false');
    await expect(page.locator('#company').getByText('Alan Turing')).toBeHidden();
    await page.keyboard.press('Space');
    await expect(page.locator('#company').getByText('Alan Turing')).toBeVisible();
  });

  test('a narrow chart is an indented list; expandLevels opens two levels', async ({ page }) => {
    await open(page);
    const ada = await page.locator('#narrow .caelrik-orgchart-node', { hasText: 'Ada Lovelace' }).boundingBox();
    const alan = await page.locator('#narrow .caelrik-orgchart-node', { hasText: 'Alan Turing' }).boundingBox();
    expect(alan.x).toBeGreaterThan(ada.x);
    expect(alan.y).toBeGreaterThan(ada.y + ada.height);
    const alanTeam = page.locator('#narrow').getByRole('button', { name: "Alan Turing's team, 1 person" });
    await expect(alanTeam).toHaveAttribute('aria-expanded', 'false');
    await expect(page.locator('#narrow').getByText('Barbara Liskov')).toBeHidden();
  });

  test('on a phone the wide chart becomes a list too', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 800 });
    await open(page);
    const scroll = page.locator('#company .caelrik-orgchart-scroll');
    expect(await scroll.evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true);
  });

  test('the search field finds people, opens their teams and goes to each one', async ({ page }) => {
    await open(page);
    const company = page.locator('#company');
    await company.getByRole('button', { name: "Ada Lovelace's team, 3 people" }).click();
    await expect(company.getByText('Barbara Liskov')).toBeHidden();

    const field = page.getByRole('searchbox', { name: 'Find a person' });
    await field.fill('engineer');
    await expect(company.getByRole('status')).toHaveText('3 people found. Press Enter to go to each one.');
    await expect(company.getByText('Barbara Liskov')).toBeVisible();
    await field.press('Enter');
    await expect(company.getByRole('status')).toHaveText('1 of 3: Alan Turing');
    await expect(company.locator('.is-current-match')).toHaveAttribute('data-person', '5');
    await field.press('ArrowDown');
    await expect(company.locator('.caelrik-orgchart-item[data-person="5"] .caelrik-orgchart-select').first()).toBeFocused();
  });

  test('every team is shown or hidden, and one team is shown alone with a path back', async ({ page }) => {
    await open(page);
    const company = page.locator('#company');
    await company.getByRole('button', { name: 'Hide every team' }).click();
    await expect(company.getByText('Ada Lovelace')).toBeHidden();
    await company.getByRole('button', { name: 'Show every team' }).click();
    await expect(company.getByText('Barbara Liskov')).toBeVisible();

    await company.getByRole('button', { name: "Show only Ada Lovelace's team" }).click();
    await expect(company.getByRole('status')).toHaveText("Showing Ada Lovelace's team.");
    await expect(company.locator('.caelrik-orgchart-name', { hasText: 'Grace Hopper' })).toBeHidden();
    await expect(company.getByText('Katherine Johnson')).toBeHidden();
    await expect(company.getByText('Barbara Liskov')).toBeVisible();
    const path = company.getByRole('navigation', { name: 'Team shown' });
    // The separators are hidden from screen readers.
    await expect(path.getByRole('button')).toHaveText(['Everyone', 'Grace Hopper']);
    await expect(path.locator('[aria-current="true"]')).toHaveText('Ada Lovelace');
    await path.getByRole('button', { name: 'Everyone' }).click();
    await expect(path).toBeHidden();
    await expect(company.getByText('Katherine Johnson')).toBeVisible();
    await expect(company.getByRole('button', { name: "Show only Ada Lovelace's team" })).toBeFocused();
  });

  test('hovering a person highlights their managers; a click chooses them', async ({ page }) => {
    await open(page);
    const company = page.locator('#company');
    await company.locator('.caelrik-orgchart-node', { hasText: 'Barbara Liskov' }).hover();
    await expect(company.locator('.is-chain')).toHaveCount(3);
    await company.locator('.caelrik-orgchart-node', { hasText: 'Dorothy Vaughan' }).click();
    await expect(page.locator('#chosen')).toHaveText('Chosen: Dorothy Vaughan');
    await company.getByRole('button', { name: 'Katherine Johnson', exact: true }).press('Enter');
    await expect(page.locator('#chosen')).toHaveText('Chosen: Katherine Johnson');
  });

  test('a team is loaded when it is opened, and its own teams after it', async ({ page }) => {
    const errors = await open(page);
    const large = page.locator('#large');
    await large.getByRole('button', { name: "Margaret Hamilton's team, 3 people" }).click();
    await expect(large.getByText('Mary Jackson', { exact: true })).toBeVisible();
    await expect(large.getByText('Miriam Mann', { exact: true })).toBeVisible();
    await large.getByRole('button', { name: "Mary Jackson's team, 1 person" }).click();
    await expect(large.getByText('Christine Darden', { exact: true })).toBeVisible();
    await expect(large.locator('.caelrik-orgchart-item[data-person="christine"]')).toHaveAttribute('data-level', '3');
    expect(errors).toEqual([]);
  });

  test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('everyone loaded is shown, and a team not loaded is a link', async ({ page }) => {
      await page.goto('/orgchart');
      await expect(page.getByRole('searchbox')).toBeHidden();
      await expect(page.locator('#company').getByText('Barbara Liskov')).toBeVisible();
      await page.locator('#large').getByRole('link', { name: "Margaret Hamilton's team, 3 people" }).click();
      await expect(page).toHaveURL(/\/orgchart\/team\/ops$/);
      await expect(page.getByText('Mary Jackson', { exact: true })).toBeVisible();
    });
  });

  for (const mode of MODES) {
    test(`no axe-core violations (${mode}), while searching and with a team alone`, async ({ page }) => {
      await open(page, { mode });
      await page.getByRole('searchbox', { name: 'Find a person' }).fill('engineer');
      await page.getByRole('searchbox', { name: 'Find a person' }).press('Enter');
      await page.locator('#company .caelrik-orgchart-node', { hasText: 'Alan Turing' }).hover();
      await page.locator('#company .caelrik-orgchart-node', { hasText: 'Dorothy Vaughan' }).click();
      expect(await axeViolations(page)).toEqual([]);
      await page.getByRole('button', { name: "Show only Ada Lovelace's team" }).click();
      await page.locator('#large').getByRole('button', { name: "Margaret Hamilton's team, 3 people" }).click();
      await expect(page.locator('#large').getByText('Mary Jackson', { exact: true })).toBeVisible();
      expect(await axeViolations(page)).toEqual([]);
    });

    test(`no axe-core violations (${mode}), with a team hidden`, async ({ page }) => {
      await open(page, { mode });
      await page.getByRole('button', { name: "Katherine Johnson's team, 1 person" }).click();
      expect(await axeViolations(page)).toEqual([]);
    });
  }
});
