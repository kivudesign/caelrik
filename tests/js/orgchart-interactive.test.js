import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { initOrgChart } from '../../resources/js/orgchart.js';
import { readOptions } from '../../resources/js/core.js';
import { loadFixture } from './helpers.js';

const item = (root, id) => root.querySelector(`.caelrik-orgchart-item[data-person="${id}"]`);
const node = (root, id) => item(root, id).querySelector(':scope > .caelrik-orgchart-node');
const toggle = (root, id) => node(root, id).querySelector(':scope > .caelrik-orgchart-toggle');
const status = (root) => root.querySelector('[data-caelrik-orgchart-status]');
const teamHtml = readFileSync(join(__dirname, 'fixtures', 'orgchart-team.html'), 'utf8');
const until = async (check) => {
  for (let i = 0; i < 40 && !check(); i += 1) {
    await new Promise((resolve) => { setTimeout(resolve, 10); });
  }
};
const said = async (root, text) => {
  for (let i = 0; i < 40 && status(root).textContent !== text; i += 1) {
    await new Promise((resolve) => { setTimeout(resolve, 10); });
  }
  return status(root).textContent;
};

describe('org chart interaction', () => {
  let root;
  let api;
  let requests;

  beforeEach(() => {
    root = loadFixture('orgchart-interactive');
    requests = [];
    const fetch = async (url, init) => {
      requests.push({ url, init });
      return { ok: true, text: async () => `<main>${teamHtml}</main>` };
    };
    api = initOrgChart(root, readOptions(root), { fetch });
  });

  test('search finds people by name or title, accents and case aside, and opens their teams', async () => {
    toggle(root, 'ada').click();
    expect(item(root, 'ada').querySelector('.caelrik-orgchart-team').hidden).toBe(true);
    expect(api.find('ENGINEER')).toEqual(['alan', 'barbara']);
    expect(item(root, 'ada').querySelector('.caelrik-orgchart-team').hidden).toBe(false);
    expect(root.classList.contains('is-searching')).toBe(true);
    expect(item(root, 'alan').classList.contains('is-match')).toBe(true);
    expect(await said(root, '2 people found. Press Enter to go to each one.')).toBe('2 people found. Press Enter to go to each one.');
    expect(api.find('dörothy')).toEqual(['dorothy']);
    expect(await said(root, '1 person found.')).toBe('1 person found.');
    expect(api.find('nobody here')).toEqual([]);
    expect(await said(root, 'Nobody found.')).toBe('Nobody found.');
    api.find('');
    expect(root.classList.contains('is-searching')).toBe(false);
    expect(root.querySelector('.is-match')).toBeNull();
  });

  test('Enter goes from one match to the next, Arrow Down moves focus to it', async () => {
    const field = root.querySelector('[data-caelrik-orgchart-find]');
    field.value = 'engineer';
    const key = (name, options = {}) => field.dispatchEvent(new KeyboardEvent('keydown', { key: name, bubbles: true, ...options }));
    key('Enter');
    expect(item(root, 'alan').classList.contains('is-current-match')).toBe(true);
    expect(await said(root, '1 of 2: Alan Turing')).toBe('1 of 2: Alan Turing');
    key('Enter');
    expect(item(root, 'barbara').classList.contains('is-current-match')).toBe(true);
    expect(item(root, 'alan').classList.contains('is-current-match')).toBe(false);
    key('Enter', { shiftKey: true });
    expect(item(root, 'alan').classList.contains('is-current-match')).toBe(true);
    key('ArrowDown');
    expect(document.activeElement).toBe(node(root, 'alan').querySelector('.caelrik-orgchart-select'));
    key('Escape');
    expect(field.value).toBe('');
    expect(root.querySelector('.is-match')).toBeNull();
  });

  test('hovering or focusing a person highlights them, their managers and their team', () => {
    node(root, 'ada').dispatchEvent(new Event('pointerover', { bubbles: true }));
    expect(root.classList.contains('is-highlighting')).toBe(true);
    expect(item(root, 'ada').classList.contains('is-active')).toBe(true);
    expect(item(root, 'grace').classList.contains('is-chain')).toBe(true);
    expect(item(root, 'alan').classList.contains('is-report')).toBe(true);
    expect(item(root, 'barbara').classList.contains('is-report')).toBe(false);
    expect(item(root, 'katherine').classList.contains('is-chain')).toBe(false);
    node(root, 'ada').dispatchEvent(new Event('pointerout', { bubbles: true }));
    expect(root.querySelector('.is-active, .is-chain, .is-report')).toBeNull();

    node(root, 'katherine').querySelector('.caelrik-orgchart-select').focus();
    expect(item(root, 'katherine').classList.contains('is-active')).toBe(true);
  });

  test('a person is chosen by a click on their card or their name', () => {
    const chosen = [];
    root.addEventListener('caelrik:select', (event) => chosen.push(event.detail));
    node(root, 'alan').querySelector('.caelrik-orgchart-title').click();
    node(root, 'katherine').querySelector('.caelrik-orgchart-select').click();
    // Their team's button and a link are not a choice.
    toggle(root, 'grace').click();
    node(root, 'ada').querySelector('a').addEventListener('click', (event) => event.preventDefault());
    node(root, 'ada').querySelector('a').click();
    expect(chosen).toEqual([
      { id: 'alan', name: 'Alan Turing', title: 'Engineer' },
      { id: 'katherine', name: 'Katherine Johnson', title: 'CFO' },
    ]);
    expect(item(root, 'katherine').classList.contains('is-selected')).toBe(true);
    expect(node(root, 'katherine').getAttribute('aria-current')).toBe('true');
    expect(item(root, 'alan').classList.contains('is-selected')).toBe(false);
    expect(api.select('grace')).toEqual({ id: 'grace', name: 'Grace Hopper', title: 'Chief executive' });
  });

  test('every team is shown or hidden, and one team is shown alone with a path back', async () => {
    toggle(root, 'ada').click();
    root.querySelector('[data-caelrik-orgchart-expand-all]').click();
    expect(toggle(root, 'ada').getAttribute('aria-expanded')).toBe('true');
    // A team that is not loaded stays closed: showing everything does not load every team.
    expect(toggle(root, 'dorothy').getAttribute('aria-expanded')).toBe('false');
    expect(requests).toEqual([]);
    root.querySelector('[data-caelrik-orgchart-collapse-all]').click();
    expect(toggle(root, 'grace').getAttribute('aria-expanded')).toBe('false');

    const focus = node(root, 'ada').querySelector('.caelrik-orgchart-focus');
    focus.click();
    expect(root.classList.contains('is-focused')).toBe(true);
    expect(item(root, 'ada').classList.contains('is-focus')).toBe(true);
    expect(item(root, 'grace').classList.contains('is-focus-up')).toBe(true);
    expect(toggle(root, 'grace').getAttribute('aria-expanded')).toBe('true');
    expect(toggle(root, 'ada').getAttribute('aria-expanded')).toBe('true');
    expect(focus.getAttribute('aria-pressed')).toBe('true');
    expect(await said(root, "Showing Ada Lovelace's team.")).toBe("Showing Ada Lovelace's team.");
    const path = root.querySelector('.caelrik-orgchart-path');
    expect(path.hidden).toBe(false);
    expect([...path.children].map((step) => step.textContent)).toEqual(['Everyone', '/', 'Grace Hopper', '/', 'Ada Lovelace']);
    expect(path.querySelectorAll('[aria-hidden="true"]')).toHaveLength(2);
    expect(path.lastElementChild.getAttribute('aria-current')).toBe('true');

    // Up one step: Grace's team, focus on her button.
    path.querySelector('[data-caelrik-orgchart-path="grace"]').click();
    expect(item(root, 'grace').classList.contains('is-focus')).toBe(true);
    expect(document.activeElement).toBe(node(root, 'grace').querySelector('.caelrik-orgchart-focus'));
    path.querySelector('[data-caelrik-orgchart-path=""]').click();
    expect(root.classList.contains('is-focused')).toBe(false);
    expect(path.hidden).toBe(true);
    expect(document.activeElement).toBe(node(root, 'grace').querySelector('.caelrik-orgchart-focus'));
  });

  test('a team not in the page is loaded when it is opened, at the level under its manager', async () => {
    const team = item(root, 'dorothy').querySelector('.caelrik-orgchart-team');
    expect(team.hidden).toBe(true);
    toggle(root, 'dorothy').click();
    expect(team.hidden).toBe(false);
    expect(requests[0].url).toBe('/people/dorothy/team');
    expect(requests[0].init.headers['X-Requested-With']).toBe('XMLHttpRequest');
    await until(() => team.children.length > 0);
    expect([...team.children].map((member) => member.dataset.person)).toEqual(['mary', 'miriam']);
    expect(item(root, 'mary').dataset.level).toBe('4');
    expect(team.dataset.caelrikOrgchartLater).toBeUndefined();
    expect(node(root, 'dorothy').querySelector('.caelrik-orgchart-more')).toBeNull();
    // Loaded people are found, highlighted and chosen like the others.
    expect(api.find('mathematician')).toEqual(['miriam']);
    // Closing and opening again does not load it twice.
    toggle(root, 'dorothy').click();
    toggle(root, 'dorothy').click();
    expect(requests).toHaveLength(1);
  });

  test('a team that cannot be loaded closes again and says so', async () => {
    root = loadFixture('orgchart-interactive');
    initOrgChart(root, readOptions(root), { fetch: async () => ({ ok: false, text: async () => '' }) });
    toggle(root, 'dorothy').click();
    expect(await said(root, "Dorothy Vaughan's team could not be loaded.")).toBe("Dorothy Vaughan's team could not be loaded.");
    expect(toggle(root, 'dorothy').getAttribute('aria-expanded')).toBe('false');
    expect(item(root, 'dorothy').querySelector('.caelrik-orgchart-team').hidden).toBe(true);
  });
});
