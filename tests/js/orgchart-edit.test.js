import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { initOrgChart } from '../../resources/js/orgchart.js';
import { readOptions } from '../../resources/js/core.js';
import { loadFixture } from './helpers.js';

const after = readFileSync(join(__dirname, 'fixtures', 'orgchart-edit-after.html'), 'utf8');
const item = (root, id) => root.querySelector(`.caelrik-orgchart-item[data-person="${id}"]`);
const node = (root, id) => item(root, id)?.querySelector(':scope > .caelrik-orgchart-node');
const toggle = (root, id) => node(root, id).querySelector(':scope > .caelrik-orgchart-toggle');
const status = (root) => root.querySelector('[data-caelrik-orgchart-status]');
const form = (root, id) => [...root.querySelectorAll('.caelrik-orgchart-change-form')]
  .find((element) => element.dataset.person === id);
const said = async (root, text) => {
  for (let i = 0; i < 40 && status(root).textContent !== text; i += 1) {
    await new Promise((resolve) => { setTimeout(resolve, 10); });
  }
  return status(root).textContent;
};
const answer = (body, { status: code = 200, type = 'text/html' } = {}) => ({
  ok: code < 400,
  status: code,
  headers: { get: () => type },
  text: async () => body,
  json: async () => JSON.parse(body),
});

describe('org chart editing', () => {
  let root;
  let api;
  let requests;
  let reply;
  let confirmed;

  beforeEach(() => {
    root = loadFixture('orgchart-edit');
    requests = [];
    reply = () => answer(`<main>${after}</main>`);
    confirmed = true;
    const fetch = async (url, init) => {
      requests.push({ url, init });
      return reply();
    };
    api = initOrgChart(root, readOptions(root), { fetch, confirm: async () => confirmed });
  });

  test('a change is sent with the token, drawn again and said; the view is kept', async () => {
    const events = [];
    root.addEventListener('caelrik:orgchartchange', (event) => events.push(event.detail));
    // What the person sees: Katherine's team closed, a search, Grace chosen.
    toggle(root, 'katherine').click();
    root.querySelector('[data-caelrik-orgchart-find]').value = 'engineer';
    api.select('grace');

    const change = form(root, 'alan');
    change.elements.name.value = 'Alan M. Turing';
    change.elements.parent.value = 'grace';
    await api.submit(change);

    expect(new URL(requests[0].url).pathname).toBe('/people/alan');
    expect(requests[0].init.headers['X-CSRF-TOKEN']).toBe('t0k3n');
    expect(requests[0].init.headers['X-Requested-With']).toBe('XMLHttpRequest');
    const sent = requests[0].init.body;
    expect([sent.get('_method'), sent.get('name'), sent.get('parent'), sent.get('_token')])
      .toEqual(['PATCH', 'Alan M. Turing', 'grace', 't0k3n']);

    // Drawn again: Alan under Grace, Barbara gone (as the server drew it).
    expect(item(root, 'alan').parentElement.closest('.caelrik-orgchart-item').dataset.person).toBe('grace');
    expect(node(root, 'alan').textContent).toContain('Alan M. Turing');
    expect(await said(root, 'Alan M. Turing changed.')).toBe('Alan M. Turing changed.');
    expect(document.activeElement).toBe(node(root, 'alan').querySelector('.caelrik-orgchart-change'));
    expect(events).toEqual([{ action: 'change', id: 'alan', name: 'Alan M. Turing' }]);
    // The view: Ada's team still closed, the search and the choice still there.
    expect(toggle(root, 'katherine').getAttribute('aria-expanded')).toBe('false');
    expect(item(root, 'katherine').querySelector('.caelrik-orgchart-team').hidden).toBe(true);
    expect(item(root, 'alan').classList.contains('is-match')).toBe(true);
    expect(item(root, 'grace').classList.contains('is-selected')).toBe(true);
  });

  test('a refused change keeps its form and says why', async () => {
    reply = () => answer('{"message": "Alan is on leave."}', { status: 422, type: 'application/json' });
    await api.submit(form(root, 'alan'));
    expect(await said(root, 'Alan is on leave. The org chart could not be changed.'))
      .toBe('Alan is on leave. The org chart could not be changed.');
    expect(node(root, 'barbara')).not.toBeNull();
  });

  test('a person is added; focus goes back to Add a person', async () => {
    const add = root.querySelector('[data-caelrik-orgchart-add]');
    add.elements.name.value = 'Annie Easley';
    add.elements.parent.value = 'ada';
    await api.submit(add);
    expect(new URL(requests[0].url).pathname).toBe('/people');
    expect(requests[0].init.body.get('_method')).toBeNull();
    expect(await said(root, 'Annie Easley added.')).toBe('Annie Easley added.');
    expect(document.activeElement).toBe(root.querySelector('.caelrik-orgchart-add'));
    expect(add.elements.name.value).toBe('');
  });

  test('a removal is confirmed first; focus goes to their manager', async () => {
    const remove = [...root.querySelectorAll('.caelrik-orgchart-remove')].find((element) => element.dataset.person === 'barbara');
    confirmed = false;
    await api.submit(remove);
    expect(requests).toEqual([]);

    confirmed = true;
    await api.submit(remove);
    expect(requests[0].init.body.get('_method')).toBe('DELETE');
    expect(item(root, 'barbara')).toBeNull();
    expect(await said(root, 'Barbara Liskov removed.')).toBe('Barbara Liskov removed.');
    expect(document.activeElement).toBe(node(root, 'alan').querySelector('.caelrik-orgchart-change'));
  });

  test('the managers are listed again when a form opens: not the person, nor the people under them', () => {
    // A person renamed in the page since it was drawn: the list follows it.
    node(root, 'katherine').querySelector('.caelrik-orgchart-name').textContent = 'Katherine G. Johnson';
    api.listManagers('ada');
    const choices = [...form(root, 'ada').elements.parent.options].map((option) => [option.value, option.textContent]);
    expect(choices).toEqual([
      ['', 'Nobody (at the top)'],
      ['grace', 'Grace Hopper'],
      ['katherine', 'Katherine G. Johnson'],
      ['dorothy', 'Dorothy Vaughan'],
    ]);
    expect(form(root, 'ada').elements.parent.value).toBe('grace');
    // Opening a form from its pencil lists them too.
    form(root, 'grace').elements.parent.innerHTML = '';
    node(root, 'grace').querySelector('.caelrik-orgchart-change').click();
    expect(form(root, 'grace').elements.parent.options).toHaveLength(1);
    node(root, 'alan').querySelector('.caelrik-orgchart-change').click();
    expect([...form(root, 'alan').elements.parent.options].map((option) => option.value))
      .toEqual(['', 'grace', 'ada', 'katherine', 'dorothy']);
  });

  test('the pencil does not choose the person', () => {
    const chosen = [];
    root.addEventListener('caelrik:select', (event) => chosen.push(event.detail.id));
    node(root, 'ada').querySelector('.caelrik-orgchart-change').click();
    expect(chosen).toEqual([]);
  });
});
