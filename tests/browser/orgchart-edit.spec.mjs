import { expect, test } from '@playwright/test';
import { axeViolations, MODES, openComponents } from './helpers.mjs';

// Each test edits a chart of its own, started again.
const open = async (page, name, options = {}) => {
  await page.request.get(`/orgchart-edit/${name}/reset`);
  return openComponents(page, { path: `/orgchart-edit/${name}`, ...options });
};

const chart = (page) => page.locator('#people');
const person = (page, id) => page.locator(`#people .caelrik-orgchart-item[data-person="${id}"]`);
const status = (page) => page.locator('#people [data-caelrik-orgchart-status]');

test.describe('org chart editing', () => {
  test('a pencil opens the Change form; a change is saved, drawn again and said', async ({ page }) => {
    const errors = await open(page, 'change');
    await chart(page).getByRole('button', { name: 'Change Ada Lovelace' }).click();
    const dialog = page.getByRole('dialog', { name: 'Change Ada Lovelace' });
    await expect(dialog).toBeVisible();
    await dialog.getByLabel('Name').fill('Ada King');
    await dialog.getByLabel('Job title').fill('Chief technology officer');
    await dialog.getByRole('button', { name: 'Save' }).click();

    await expect(status(page)).toHaveText('Ada King changed.');
    await expect(dialog).toBeHidden();
    await expect(person(page, 'ada').locator('.caelrik-orgchart-title').first()).toHaveText('Chief technology officer');
    await expect(chart(page).getByRole('button', { name: 'Change Ada King' })).toBeFocused();
    expect(errors).toEqual([]);
  });

  test('from the keyboard: a person loaded with their team is moved to another manager', async ({ page }) => {
    await open(page, 'move');
    // Alan is under Ada, whose team is loaded when it is opened, with its forms.
    await chart(page).getByRole('button', { name: "Ada Lovelace's team, 2 people" }).click();
    await expect(person(page, 'alan')).toBeVisible();
    await chart(page).getByRole('button', { name: 'Change Alan Turing' }).focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Change Alan Turing' });
    // Not Alan himself, nor Barbara under him.
    await expect(dialog.getByLabel('Reports to').locator('option'))
      .toHaveText(['Nobody (at the top)', 'Grace Hopper', 'Ada Lovelace', 'Katherine Johnson']);
    await dialog.getByLabel('Reports to').selectOption({ label: 'Katherine Johnson' });
    await dialog.getByLabel('Name').press('Enter');

    await expect(status(page)).toHaveText('Alan Turing changed.');
    await expect(person(page, 'katherine').locator('.caelrik-orgchart-item[data-person="alan"]')).toBeVisible();
    // Barbara moved with him: his team, loaded when opened.
    await chart(page).getByRole('button', { name: "Alan Turing's team, 1 person" }).click();
    await expect(person(page, 'barbara')).toBeVisible();
  });

  test('a person is added under a manager; focus goes back to Add a person', async ({ page }) => {
    await open(page, 'add');
    await chart(page).getByRole('button', { name: 'Add a person' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add a person' });
    await dialog.getByLabel('Name').fill('Dorothy Vaughan');
    await dialog.getByLabel('Job title').fill('Accountant');
    await dialog.getByLabel('Reports to').selectOption({ label: 'Katherine Johnson' });
    await dialog.getByRole('button', { name: 'Add a person' }).click();

    await expect(status(page)).toHaveText('Dorothy Vaughan added.');
    await expect(person(page, 'katherine').getByText('Dorothy Vaughan', { exact: true })).toBeVisible();
    await expect(chart(page).getByRole('button', { name: 'Add a person' })).toBeFocused();
  });

  test('a refused change keeps its form open and says why', async ({ page }) => {
    await open(page, 'refused');
    await chart(page).getByRole('button', { name: 'Change Katherine Johnson' }).click();
    const dialog = page.getByRole('dialog', { name: 'Change Katherine Johnson' });
    await dialog.getByLabel('Job title').fill('Locked');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(status(page)).toHaveText('That person is locked. The org chart could not be changed.');
    await expect(dialog).toBeVisible();
  });

  test('a person is removed after a confirmation; their team goes to their manager', async ({ page }) => {
    await open(page, 'remove');
    await chart(page).getByRole('button', { name: 'Change Ada Lovelace' }).click();
    await page.getByRole('dialog', { name: 'Change Ada Lovelace' }).getByRole('button', { name: 'Remove Remove Ada Lovelace' }).click();
    const confirm = page.getByRole('alertdialog', {
      name: 'Remove Ada Lovelace? The people who report to them stay, under their manager.',
    });
    await confirm.getByRole('button', { name: 'Cancel' }).click();
    await expect(person(page, 'ada')).toHaveCount(1);
    await expect(chart(page).getByRole('button', { name: 'Change Ada Lovelace' })).toBeFocused();

    await chart(page).getByRole('button', { name: 'Change Ada Lovelace' }).click();
    await page.getByRole('dialog', { name: 'Change Ada Lovelace' }).getByRole('button', { name: 'Remove Remove Ada Lovelace' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Remove' }).click();
    await expect(status(page)).toHaveText('Ada Lovelace removed.');
    await expect(person(page, 'ada')).toHaveCount(0);
    await expect(person(page, 'grace').locator('.caelrik-orgchart-item[data-person="alan"]')).toBeVisible();
    await expect(chart(page).getByRole('button', { name: 'Change Grace Hopper' })).toBeFocused();
  });

  test('a search and a team shown alone stay after a change', async ({ page }) => {
    await open(page, 'view');
    await chart(page).getByRole('button', { name: "Show only Ada Lovelace's team" }).click();
    await expect(person(page, 'alan')).toBeVisible();
    await page.getByRole('searchbox', { name: 'Find a person' }).fill('alan');
    await expect(status(page)).toHaveText('1 person found.');
    await chart(page).getByRole('button', { name: 'Change Alan Turing' }).click();
    const dialog = page.getByRole('dialog', { name: 'Change Alan Turing' });
    await dialog.getByLabel('Job title').fill('Head of engineering');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(status(page)).toHaveText('Alan Turing changed.');
    // Still Ada's team alone (loaded again), and Alan still found.
    await expect(chart(page).getByRole('navigation', { name: 'Team shown' })).toBeVisible();
    await expect(person(page, 'katherine')).toBeHidden();
    await expect(person(page, 'alan')).toHaveClass(/is-match/);
    await expect(person(page, 'alan').locator('.caelrik-orgchart-title').first()).toHaveText('Head of engineering');
  });

  test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('the forms open and are sent as pages', async ({ page }) => {
      await page.request.get('/orgchart-edit/nojs/reset');
      await page.goto('/orgchart-edit/nojs');
      await chart(page).getByRole('button', { name: 'Change Katherine Johnson' }).click();
      const dialog = page.getByRole('dialog', { name: 'Change Katherine Johnson' });
      await dialog.getByLabel('Name').fill('Katherine Coleman Johnson');
      await dialog.getByRole('button', { name: 'Save' }).click();
      await expect(page).toHaveURL(/\/orgchart-edit\/nojs$/);
      await expect(person(page, 'katherine').locator('.caelrik-orgchart-name').first()).toHaveText('Katherine Coleman Johnson');

      await chart(page).getByRole('button', { name: 'Add a person' }).click();
      const add = page.getByRole('dialog', { name: 'Add a person' });
      await add.getByLabel('Name').fill('Mary Jackson');
      await add.getByLabel('Reports to').selectOption({ label: 'Grace Hopper' });
      await add.getByRole('button', { name: 'Add a person' }).click();
      await expect(person(page, 'grace').getByText('Mary Jackson', { exact: true })).toBeVisible();
    });
  });

  for (const mode of MODES) {
    test(`no axe-core violations (${mode}), with a form open`, async ({ page }) => {
      await open(page, `axe-${mode}`, { mode });
      expect(await axeViolations(page)).toEqual([]);
      await chart(page).getByRole('button', { name: 'Change Ada Lovelace' }).click();
      await expect(page.getByRole('dialog', { name: 'Change Ada Lovelace' })).toBeVisible();
      expect(await axeViolations(page)).toEqual([]);
    });
  }
});
