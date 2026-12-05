import { expect, test } from '@playwright/test';
import { axeViolations, MODES, openComponents } from './helpers.mjs';

// Each test edits a board of its own, started again.
const open = async (page, name, options = {}) => {
  await page.request.get(`/taskboard-edit/${name}/reset`);
  return openComponents(page, { path: `/taskboard-edit/${name}`, ...options });
};

const board = (page) => page.locator('#plan');
const status = (page) => page.locator('#plan > [role=status]');
const titles = (page, column) => page.locator(`#plan .caelrik-board-cards[data-column="${column}"] .caelrik-board-card-title`);

test.describe('task board: adding cards and columns', () => {
  test('Add a card opens its form; the card is saved, drawn, focused and said', async ({ page }) => {
    const errors = await open(page, 'card');
    await board(page).getByRole('button', { name: 'Add a card to To do' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add a card to To do' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByLabel('Title')).toBeFocused();
    await dialog.getByLabel('Title').fill('Ship it');
    await dialog.getByLabel('Description').fill('On Friday.');
    await dialog.getByRole('button', { name: 'Add a card' }).click();

    await expect(status(page)).toHaveText('Added Ship it to To do.');
    await expect(dialog).toBeHidden();
    await expect(titles(page, 'todo')).toHaveText(['Write docs', 'Ship it']);
    await expect(board(page).locator('.caelrik-board-card').filter({ hasText: 'Ship it' })).toBeFocused();
    await expect(board(page).locator('.caelrik-board-card').filter({ hasText: 'Ship it' })).toContainText('On Friday.');
    expect(errors).toEqual([]);
  });

  test('from the keyboard: a column is added, then a card is moved into it', async ({ page }) => {
    await open(page, 'column');
    await board(page).getByRole('button', { name: 'Add a column' }).focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Add a column' });
    await page.keyboard.type('In review');
    await dialog.getByLabel('Most cards').fill('2');
    await page.keyboard.press('Enter');

    await expect(status(page)).toHaveText('Added the column In review.');
    await expect(board(page).getByRole('heading', { name: /In review/ })).toContainText('0 of 2 cards');
    await expect(board(page).getByRole('button', { name: 'Add a card to In review' })).toBeFocused();

    // The new column is in every card's Move choice (In progress, full, is skipped).
    const card = board(page).locator('.caelrik-board-card').filter({ hasText: 'Write docs' });
    await card.getByLabel('Move Write docs to').selectOption({ label: 'In review' });
    await card.getByRole('button', { name: 'Move' }).click();
    await expect(status(page)).toHaveText('Moved Write docs to In review, position 1 of 1.');
    await page.reload();
    await expect(titles(page, 'in-review')).toHaveText(['Write docs']);
  });

  test('a refused card keeps its form open and says why; a full column sends nothing', async ({ page }) => {
    await open(page, 'refused');
    await board(page).getByRole('button', { name: 'Add a card to To do' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add a card to To do' });
    await dialog.getByLabel('Title').fill('Nope');
    await dialog.getByRole('button', { name: 'Add a card' }).click();
    const text = 'There is already a card named Nope. The board could not be changed.';
    await expect(dialog.getByText(text)).toBeVisible();
    await expect(dialog.getByLabel('Title')).toBeFocused();
    await expect(status(page)).toHaveText(text);
    await page.keyboard.press('Escape');

    let sent = 0;
    page.on('request', (request) => { sent += request.method() === 'POST' ? 1 : 0; });
    await board(page).getByRole('button', { name: 'Add a card to In progress' }).click();
    const full = page.getByRole('dialog', { name: 'Add a card to In progress' });
    await full.getByLabel('Title').fill('More');
    await full.getByRole('button', { name: 'Add a card' }).click();
    await expect(full.getByText('In progress is full. The board could not be changed.')).toBeVisible();
    expect(sent).toBe(0);
  });

  test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('the forms open and are sent as pages', async ({ page }) => {
      await page.request.get('/taskboard-edit/nojs/reset');
      await page.goto('/taskboard-edit/nojs');
      await board(page).getByRole('button', { name: 'Add a column' }).click();
      const column = page.getByRole('dialog', { name: 'Add a column' });
      await column.getByLabel('Name').fill('Done');
      await column.getByRole('button', { name: 'Add a column' }).click();
      await expect(page).toHaveURL(/\/taskboard-edit\/nojs$/);
      await expect(board(page).getByRole('heading', { name: /Done/ })).toBeVisible();

      await board(page).getByRole('button', { name: 'Add a card to Done' }).click();
      const card = page.getByRole('dialog', { name: 'Add a card to Done' });
      await card.getByLabel('Title').fill('Plan');
      await card.getByRole('button', { name: 'Add a card' }).click();
      await expect(titles(page, 'done')).toHaveText(['Plan']);
    });
  });

  for (const mode of MODES) {
    test(`no axe-core violations (${mode}), with a form open`, async ({ page }) => {
      await open(page, `axe-${mode}`, { mode });
      expect(await axeViolations(page)).toEqual([]);
      await board(page).getByRole('button', { name: 'Add a column' }).click();
      await expect(page.getByRole('dialog', { name: 'Add a column' })).toBeVisible();
      expect(await axeViolations(page)).toEqual([]);
    });
  }
});
