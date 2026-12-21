import {
  buildGridConfig, filterParams, matchesFilters, readFilters,
} from '../../resources/js/grid-config.js';
import { initGrid } from '../../resources/js/grid.js';
import { readOptions } from '../../resources/js/core.js';
import { loadFixture } from './helpers.js';

describe('grid config', () => {
  test('maps PHP columns to DataTables columns', () => {
    const config = buildGridConfig({
      columns: [{ field: 'name', title: 'Name', sortable: false, searchable: true, visible: true }],
      pageSize: 25,
    });

    expect(config.columns[0]).toMatchObject({ data: 'name', title: 'Name', orderable: false, searchable: true });
    expect(config.pageLength).toBe(25);
    expect(config.serverSide).toBeUndefined();
  });

  test('enables server-side mode and reads the Caelrik envelope', () => {
    const config = buildGridConfig({ columns: [], url: '/users/data' });

    expect(config.serverSide).toBe(true);
    // DataTables reads these paths in {data, meta}: rows, the draw counter and the counts.
    expect(config.ajax.dataSrc).toEqual({
      data: 'data',
      draw: 'meta.draw',
      recordsTotal: 'meta.total',
      recordsFiltered: 'meta.filtered',
    });
  });

  test('cells of rows from the endpoint show their value as text', () => {
    const config = buildGridConfig({
      columns: [{ field: 'name', title: 'Name' }, { field: 'active', title: 'Active' }],
      url: '/users/data',
    });
    const [name, active] = config.columns;

    expect(name.render('<img src=x onerror=alert(1)> & co', 'display')).toBe('&lt;img src=x onerror=alert(1)&gt; &amp; co');
    expect(active.render(true, 'display')).toBe('Yes');
    expect(active.render(null, 'display')).toBe('');
    // Sorting, searching and export keep the value itself.
    expect(name.render('<b>Ada</b>', 'sort')).toBe('<b>Ada</b>');
    expect(active.render(false, 'filter')).toBe(false);
  });

  test('a formatted column of rows from the endpoint shows the HTML sent with the row', () => {
    const config = buildGridConfig({
      columns: [{ field: 'status', title: 'Status', formatted: true }, { field: 'name', title: 'Name' }],
      url: '/orders/data',
    });
    const [status, name] = config.columns;
    const row = { status: 'paid', name: '<b>Ada</b>', '@cells': { status: '<span class="badge">Paid</span>', name: '<i>x</i>' } };

    expect(status.render('paid', 'display', row)).toBe('<span class="badge">Paid</span>');
    expect(status.render('paid', 'sort', row)).toBe('paid');
    // Only a formatted column takes it; without it, the value as text.
    expect(name.render('<b>Ada</b>', 'display', row)).toBe('&lt;b&gt;Ada&lt;/b&gt;');
    expect(status.render('<b>open</b>', 'display', { status: '<b>open</b>' })).toBe('&lt;b&gt;open&lt;/b&gt;');
  });

  test('cells of client-side rows keep what PHP wrote', () => {
    const config = buildGridConfig({ columns: [{ field: 'name', title: 'Name' }] });

    expect(config.columns[0].render).toBeUndefined();
  });

  test('raw options from PHP override generated ones', () => {
    expect(buildGridConfig({ columns: [], options: { pageLength: 5, order: [[0, 'desc']] } }))
      .toMatchObject({ pageLength: 5, order: [[0, 'desc']] });
  });
});

describe('grid integration (DataTables)', () => {
  test('enhances the PHP-rendered table with paging, search and export buttons', () => {
    const table = loadFixture('grid');
    const grid = initGrid(table, readOptions(table));

    expect(grid.rows().count()).toBe(3);
    expect(table.querySelectorAll('tbody tr')).toHaveLength(2);
    expect(document.querySelector('.dt-search input')).not.toBeNull();
    expect([...document.querySelectorAll('.dt-buttons button')].map((b) => b.textContent.trim()))
      .toEqual(['Copy', 'CSV']);

    grid.search('hopper').draw();
    expect(table.querySelectorAll('tbody tr')).toHaveLength(1);
    expect(table.querySelector('tbody td:nth-child(2)').textContent).toBe('Grace Hopper');

    grid.destroy();
  });
});

describe('grid default sort and texts', () => {
  test('a default sort orders by its column, wherever the selection column puts it', () => {
    const columns = [{ field: 'name' }, { field: 'joined' }];
    expect(buildGridConfig({ columns, sort: { field: 'joined', direction: 'desc' } }).order).toEqual([[1, 'desc']]);
    expect(buildGridConfig({
      columns, sort: { field: 'joined', direction: 'desc' }, selection: { key: 'id', name: 'ids', labels: {} },
    }).order).toEqual([[2, 'desc']]);
    expect(buildGridConfig({ columns, sort: { field: 'unknown', direction: 'asc' } }).order).toBeUndefined();
  });

  test("translated texts reach DataTables, beside the empty states'", () => {
    const table = loadFixture('grid');
    const options = {
      ...readOptions(table),
      emptyHtml: '<p>Nothing</p>',
      language: { search: 'Rechercher :', aria: { paginate: { next: 'Suivant' } }, buttons: { copy: 'Copier' } },
    };
    expect(buildGridConfig(options).language).toMatchObject({ emptyTable: '<p>Nothing</p>', search: 'Rechercher :' });

    const grid = initGrid(table, options);
    expect(document.querySelector('.dt-search label').textContent).toBe('Rechercher :');
    expect(document.querySelector('.dt-buttons button').textContent.trim()).toBe('Copier');
    grid.destroy();
  });
});

describe('grid filters', () => {
  const columns = [
    { field: 'name', filter: { type: 'text' } },
    { field: 'role', filter: { type: 'select' } },
    { field: 'joined', filter: { type: 'dateRange' } },
    { field: 'city' },
  ];

  test('readFilters keeps the filled filters, typed by their column', () => {
    document.body.innerHTML = `<div id="bar">
      <input data-caelrik-filter="name" value="  ada ">
      <select data-caelrik-filter="role"><option value="" selected>Any</option></select>
      <input data-caelrik-filter="joined" data-caelrik-filter-end="from" value="">
      <input data-caelrik-filter="joined" data-caelrik-filter-end="to" value="2026-01-31">
    </div>`;

    expect(readFilters(document.getElementById('bar'), columns)).toEqual([
      { field: 'name', type: 'text', value: 'ada' },
      { field: 'joined', type: 'dateRange', from: '', to: '2026-01-31' },
    ]);
    expect(readFilters(null, columns)).toEqual([]);
  });

  test('filterParams writes them as respond() reads them', () => {
    expect(filterParams([
      { field: 'name', type: 'text', value: 'ada' },
      { field: 'joined', type: 'dateRange', from: '', to: '2026-01-31' },
    ])).toEqual({ name: 'ada', joined: { to: '2026-01-31' } });
  });

  test('matchesFilters: text contains, ignoring case; exact values; date ranges with both days included', () => {
    const row = { name: 'Ada Lovelace', role: 'admin', joined: '2026-01-31 18:30:00', empty: '' };
    const read = (field) => row[field];

    expect(matchesFilters([{ field: 'name', type: 'text', value: 'LOVE' }], read)).toBe(true);
    expect(matchesFilters([{ field: 'role', type: 'select', value: 'adm' }], read)).toBe(false);
    expect(matchesFilters([{ field: 'joined', type: 'dateRange', from: '2026-01-01', to: '2026-01-31' }], read)).toBe(true);
    expect(matchesFilters([{ field: 'joined', type: 'dateRange', from: '2026-02-01', to: '' }], read)).toBe(false);
    expect(matchesFilters([{ field: 'empty', type: 'dateRange', from: '', to: '2026-12-31' }], read)).toBe(false);
  });

  test('server-side requests carry the filters; searching stays on without the search box', () => {
    const config = buildGridConfig(
      { columns, url: '/people', searchable: false },
      { filters: () => [{ field: 'role', type: 'select', value: 'admin' }] },
    );
    const data = { draw: 1 };
    config.ajax.data(data);

    expect(data.filter).toEqual({ role: 'admin' });
    expect(config.searching).toBe(true);
    expect(config.layout.topEnd).toBeNull();
    expect(buildGridConfig({ columns: [{ field: 'a' }], searchable: false }).searching).toBe(false);
  });

  test('the filter bar filters client-side rows and clears them', () => {
    jest.useFakeTimers();
    const table = loadFixture('grid-filters');
    const bar = document.getElementById('people-filters');
    const grid = initGrid(table, readOptions(table));
    const names = () => [...table.querySelectorAll('tbody tr td:first-child')].map((cell) => cell.textContent);
    const change = (id, value) => {
      const control = document.getElementById(id);
      control.value = value;
      control.dispatchEvent(new Event('change', { bubbles: true }));
    };

    expect(bar.hidden).toBe(false);
    expect(document.querySelector('.dt-search')).toBeNull();

    change('people-filter-role', 'admin');
    expect(names()).toEqual(['Ada Lovelace', 'Grace Hopper']);

    change('people-filter-joined-from', '2026-01-31');
    expect(names()).toEqual(['Ada Lovelace']);

    change('people-filter-role', '');
    change('people-filter-joined-from', '');
    change('people-filter-active', '0');
    expect(names()).toEqual(['Alan Turing']);

    change('people-filter-active', '');
    const name = document.getElementById('people-filter-name');
    name.value = 'TOR';
    name.dispatchEvent(new Event('input', { bubbles: true }));
    expect(names()).toHaveLength(4);
    jest.advanceTimersByTime(300);
    expect(names()).toEqual(['Linus Torvalds']);

    bar.querySelector('[data-caelrik-filter-clear]').click();
    expect(name.value).toBe('');
    expect(names()).toHaveLength(4);

    grid.destroy();
    jest.useRealTimers();
  });
});

describe('grid empty states', () => {
  test('a grid without rows shows its empty state, with its action', () => {
    const table = loadFixture('grid-empty');
    const grid = initGrid(table, readOptions(table));
    const cell = table.querySelector('tbody td');

    expect(cell.querySelector('.caelrik-grid-empty-title').textContent).toBe('No invitations yet');
    expect(cell.querySelector('.caelrik-grid-empty-description').textContent).toBe('Invite your team to get started.');
    expect(cell.querySelector('a').getAttribute('href')).toBe('/invite');
    grid.destroy();
  });

  test('when filters match nothing, a button clears them and focus moves to the first filter', () => {
    const table = loadFixture('grid-filters');
    const grid = initGrid(table, readOptions(table));
    const name = document.getElementById('people-filter-name');
    const role = document.getElementById('people-filter-role');
    role.value = 'admin';
    role.dispatchEvent(new Event('change', { bubbles: true }));
    name.value = 'nobody';
    name.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));

    expect(table.querySelector('.caelrik-grid-empty-title').textContent).toBe('No rows match your search or filters');
    table.querySelector('[data-caelrik-grid-reset]').click();

    expect([name.value, role.value]).toEqual(['', '']);
    expect(table.querySelectorAll('tbody tr')).toHaveLength(4);
    expect(document.activeElement).toBe(name);
    grid.destroy();
  });
});

describe('grid filter redraws', () => {
  test('leaving a text filter does not draw again with the same filters', () => {
    jest.useFakeTimers();
    const table = loadFixture('grid-filters');
    const grid = initGrid(table, readOptions(table));
    let draws = 0;
    grid.on('draw', () => { draws += 1; });
    const name = document.getElementById('people-filter-name');

    name.value = 'ada';
    name.dispatchEvent(new Event('input', { bubbles: true }));
    jest.advanceTimersByTime(300);
    expect(draws).toBe(1);

    // Focus moving on fires change, with the value already applied.
    name.dispatchEvent(new Event('change', { bubbles: true }));
    name.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    expect(draws).toBe(1);

    grid.destroy();
    jest.useRealTimers();
  });
});
