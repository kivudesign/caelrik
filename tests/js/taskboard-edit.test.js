import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { initTaskBoard } from '../../resources/js/taskboard.js';
import { readOptions } from '../../resources/js/core.js';
import { loadFixture } from './helpers.js';

const after = readFileSync(join(__dirname, 'fixtures', 'taskboard-edit-after.html'), 'utf8');
const answer = (body, { status = 200, type = 'text/html' } = {}) => ({
  ok: status < 400,
  status,
  headers: { get: () => type },
  text: async () => body,
  json: async () => JSON.parse(body),
});

describe('task board: adding cards and columns', () => {
  let root;
  let api;
  let requests;
  let reply;

  const form = (id) => root.querySelector(`#${id} form`);
  const titles = (column) => [...root.querySelectorAll(`.caelrik-board-cards[data-column="${column}"] .caelrik-board-card-title`)]
    .map((node) => node.textContent);
  const said = async (text) => {
    const status = root.querySelector(':scope > [role=status]');
    for (let i = 0; i < 40 && status.textContent !== text; i += 1) {
      await new Promise((resolve) => { setTimeout(resolve, 10); });
    }
    return status.textContent;
  };

  beforeEach(() => {
    root = loadFixture('taskboard-edit');
    requests = [];
    reply = () => answer(`<main>${after}</main>`);
    const fetch = async (url, init) => {
      requests.push({ url, init });
      return reply();
    };
    api = initTaskBoard(root, readOptions(root), { fetch });
  });

  test('PHP writes an Add a card form for each column and an Add a column form', () => {
    const button = root.querySelector('.caelrik-board-column[data-column="todo"] .caelrik-board-add-card');
    expect(button.getAttribute('popovertarget')).toBe('plan-add-todo');
    expect(button.textContent).toContain('Add a card to To do');
    expect(form('plan-add-todo').elements.column.value).toBe('todo');
    expect(form('plan-add-todo').elements.description).toBeTruthy();
    expect(root.querySelector('.caelrik-board-add-column').getAttribute('popovertarget')).toBe('plan-new-column');
    expect(form('plan-new-column').elements.limit.type).toBe('number');
  });

  test('a card is sent with the token, the board is drawn again, and the new card has the focus', async () => {
    const events = [];
    root.addEventListener('caelrik:boardchange', (event) => events.push(event.detail));
    const add = form('plan-add-todo');
    add.elements.title.value = 'Ship it';
    await api.add(add);

    expect(new URL(requests[0].url).pathname).toBe('/tasks');
    expect(requests[0].init.headers['X-CSRF-TOKEN']).toBe('t0k3n');
    expect(requests[0].init.headers['X-Requested-With']).toBe('XMLHttpRequest');
    expect(Object.fromEntries(requests[0].init.body)).toMatchObject({ title: 'Ship it', column: 'todo', _token: 't0k3n' });
    expect(titles('todo')).toEqual(['Write docs', 'Ship it']);
    expect(document.activeElement.dataset.id).toBe('3');
    expect(await said('Added Ship it to To do.')).toBe('Added Ship it to To do.');
    expect(events).toEqual([{ action: 'addCard', id: '3', column: 'todo', name: 'Ship it' }]);
    expect(root.querySelector('.caelrik-board-column[data-column="todo"] [data-caelrik-board-count] .visually-hidden').textContent)
      .toBe('2 cards');
  });

  test('a column is sent, drawn, and its Add a card button has the focus', async () => {
    const events = [];
    root.addEventListener('caelrik:boardchange', (event) => events.push(event.detail));
    const add = form('plan-new-column');
    add.elements.name.value = 'In review';
    await api.add(add);

    expect(new URL(requests[0].url).pathname).toBe('/columns');
    expect(Object.fromEntries(requests[0].init.body)).toMatchObject({ name: 'In review', limit: '' });
    expect([...root.querySelectorAll('.caelrik-board-cards')].map((list) => list.dataset.column))
      .toEqual(['todo', 'doing', 'review']);
    expect(document.activeElement).toBe(root.querySelector('[popovertarget="plan-add-review"]'));
    expect(root.querySelector('#plan-add-review form')).toBeTruthy();
    expect(await said('Added the column In review.')).toBe('Added the column In review.');
    expect(events[0]).toMatchObject({ action: 'addColumn', column: 'review', name: 'In review' });
  });

  test('cards moved after a new column are told its name', async () => {
    const add = form('plan-new-column');
    add.elements.name.value = 'In review';
    await api.add(add);
    requests.length = 0;
    reply = () => answer('{"message":"Moved."}', { type: 'application/json' });

    const card = root.querySelector('.caelrik-board-card[data-id="1"]');
    const move = card.querySelector('.caelrik-board-move');
    move.querySelector('select').value = 'review';
    move.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));

    expect(titles('review')).toEqual(['Write docs']);
    expect(await said('Moved Write docs to In review, position 1 of 1.')).toBe('Moved Write docs to In review, position 1 of 1.');
  });

  test('a refused change keeps the form, says why in it and in the status, and keeps the board', async () => {
    reply = () => answer('{"message":"There is already a column named Done."}', { status: 422, type: 'application/json' });
    const add = form('plan-new-column');
    add.elements.name.value = 'Done';
    await api.add(add);

    const error = add.querySelector('[data-caelrik-board-error]');
    const text = 'There is already a column named Done. The board could not be changed.';
    expect(error.hidden).toBe(false);
    expect(error.textContent).toBe(text);
    expect(add.elements.name.getAttribute('aria-describedby')).toContain(error.id);
    expect(document.activeElement).toBe(add.elements.name);
    expect(await said(text)).toBe(text);
    expect(root.querySelectorAll('.caelrik-board-cards')).toHaveLength(2);
  });

  test('a full column takes no new card, and nothing is sent', async () => {
    const add = form('plan-add-doing');
    add.elements.title.value = 'More';
    await api.add(add);

    expect(requests).toHaveLength(0);
    expect(add.querySelector('[data-caelrik-board-error]').textContent)
      .toBe('In progress is full. The board could not be changed.');
  });

  test('the forms are sent by their submit button', async () => {
    const add = form('plan-add-todo');
    add.elements.title.value = 'Ship it';
    add.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    expect(await said('Added Ship it to To do.')).toBe('Added Ship it to To do.');
    expect(requests).toHaveLength(1);
  });
});
