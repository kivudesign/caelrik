import { actionHtml } from '../../resources/js/action.js';
import { refresh, refreshAfterAction, REFRESH_EVENT } from '../../resources/js/refresh.js';

describe('refresh', () => {
  afterEach(() => {
    document.body.innerHTML = '';
  });

  const listen = (id) => {
    const element = document.getElementById(id);
    const seen = [];
    element.addEventListener(REFRESH_EVENT, () => seen.push(id));
    return seen;
  };
  const actionEvent = (target, detail) => {
    const event = new CustomEvent('caelrik:action', { bubbles: true, detail });
    Object.defineProperty(event, 'target', { value: target });
    return event;
  };

  test('asks each element by its id, and says when one is not on the page', () => {
    document.body.innerHTML = '<table id="members"></table><div id="sales"></div>';
    const members = listen('members');
    const sales = listen('sales');
    const warn = jest.spyOn(console, 'warn').mockImplementation(() => {});

    refresh('members', 'sales', 'nothing');

    expect([members, sales]).toEqual([['members'], ['sales']]);
    expect(warn).toHaveBeenCalledWith('Caelrik: there is no element #nothing to refresh.');
    warn.mockRestore();
  });

  test('a request action that succeeded refreshes what it names; one that failed does not', () => {
    document.body.innerHTML = '<table id="members"></table><div id="kpis"></div>'
      + '<form class="caelrik-action" data-caelrik-refresh="members kpis"><button>New</button></form>';
    const members = listen('members');
    const kpis = listen('kpis');
    const form = document.querySelector('form');

    refreshAfterAction(actionEvent(form, { ok: false }));
    expect(members).toEqual([]);

    refreshAfterAction(actionEvent(form, { ok: true }));
    expect([members, kpis]).toEqual([['members'], ['kpis']]);
  });

  test('a bulk action names them in the event; a grid is not refreshed by its own rows', () => {
    document.body.innerHTML = '<table id="members" data-caelrik="grid"><tbody><tr><td>'
      + '<form class="caelrik-action" data-caelrik-refresh="members kpis"></form></td></tr></tbody></table>'
      + '<div id="kpis"></div><form id="bulk"></form>';
    const members = listen('members');
    const kpis = listen('kpis');

    refreshAfterAction(actionEvent(document.querySelector('td form'), { ok: true }));
    expect([members, kpis]).toEqual([[], ['kpis']]);

    refreshAfterAction(actionEvent(document.getElementById('bulk'), { ok: true, refresh: 'members' }));
    expect(members).toEqual(['members']);
  });

  test('the rows a server-side grid draws carry the ids too', () => {
    const html = actionHtml({
      name: 'archive', label: 'Archive', url: '/items/{id}/archive', request: true, method: 'POST', className: 'btn', refresh: 'kpis',
    }, { id: 7 });

    expect(html).toContain('data-caelrik-refresh="kpis"');
  });
});
