import { jest } from '@jest/globals';
import {
  initTimeline, readTimeline, safeUrl, trackTimeline,
} from '../../resources/js/timeline.js';
import { submitAction } from '../../resources/js/action.js';
import { readOptions } from '../../resources/js/core.js';
import { loadFixture } from './helpers.js';

const answer = (body, ok = true) => Promise.resolve({ ok, status: ok ? 200 : 500, json: () => Promise.resolve(body) });
// Lets the awaited fetch, json(), the update queue and DOMPurify's import settle.
const settle = async () => {
  for (let i = 0; i < 20; i += 1) {
    await Promise.resolve();
  }
  await new Promise(jest.requireActual('timers').setImmediate);
};
const titles = (list) => [...list.querySelectorAll('.caelrik-timeline-title')].map((title) => title.textContent);
const status = (list) => document.getElementById(`${list.id}-status`);

describe('timeline answers', () => {
  test('events, the current step and the end; what is not an event is left out', () => {
    expect(readTimeline({
      events: [
        {
          key: 'shipped', title: 'Shipped', time: 'Nov 3', color: 'success', url: '/track/1', current: true,
        },
        { title: '' },
        { key: 'x' },
        'Shipped',
      ],
      current: 'shipped',
      done: true,
    })).toEqual({
      events: [{
        key: 'shipped', title: 'Shipped', time: 'Nov 3', color: 'success', url: '/track/1', current: true,
      }],
      current: 'shipped',
      done: true,
    });
    expect(readTimeline({ title: 'One', color: 'pink' }).events).toEqual([
      {
        title: 'One', key: null, color: null, url: null,
      },
    ]);
    expect(readTimeline([{ title: 'A' }, { title: 'B' }]).events).toHaveLength(2);
    expect(readTimeline({ current: null })).toEqual({ events: [], current: null });
    expect(readTimeline(null)).toEqual({ events: [] });
  });

  test('a link is relative, http or https', () => {
    expect(safeUrl('/track/1')).toBe('/track/1');
    expect(safeUrl('https://example.com')).toBe('https://example.com');
    expect(safeUrl('javascript:alert(1)')).toBeNull();
    expect(safeUrl('java\tscript:alert(1)')).toBeNull();
    expect(safeUrl('data:text/html,x')).toBeNull();
    expect(safeUrl(7)).toBe('7');
    expect(safeUrl({})).toBeNull();
  });
});

describe('a live timeline', () => {
  let timeline;

  beforeEach(() => {
    jest.useFakeTimers();
    global.fetch = jest.fn();
    jest.spyOn(console, 'error').mockImplementation(() => {});
  });

  afterEach(() => {
    timeline?.stop();
    timeline = null;
    jest.useRealTimers();
    jest.restoreAllMocks();
    delete global.fetch;
  });

  const start = (fixture) => {
    const list = loadFixture(fixture);
    timeline = initTimeline(list, readOptions(list));
    return list;
  };

  test('asks its URL, adds new events, updates known ones, moves the current step and says so', async () => {
    global.fetch
      .mockReturnValueOnce(answer({
        events: [
          { key: 'ordered', title: 'Ordered', time: 'Nov 1' },
          { key: 'packed', title: 'Packed', time: 'Nov 2' },
          {
            key: 'shipped', title: 'Shipped', time: 'Nov 3', datetime: '2026-11-03T08:00:00+00:00',
            content: 'By post <fast>.', url: '/track/1', color: 'info', current: true,
          },
        ],
      }))
      .mockReturnValueOnce(answer({ events: [{ key: 'delivered', title: 'Delivered', marker: '✓' }], current: 'delivered', done: true }));
    const changes = [];
    const list = start('timeline-live');
    list.addEventListener('caelrik:timeline', (event) => changes.push(event.detail));
    await settle();

    expect(global.fetch).toHaveBeenCalledWith('/orders/1042/events', expect.objectContaining({ cache: 'no-store' }));
    expect(titles(list)).toEqual(['Ordered', 'Packed', 'Shipped']);
    const shipped = list.querySelector('[data-key="shipped"]');
    expect(shipped.querySelector('h3.caelrik-timeline-title a').getAttribute('href')).toBe('/track/1');
    expect(shipped.querySelector('time').getAttribute('datetime')).toBe('2026-11-03T08:00:00+00:00');
    expect(shipped.querySelector('time').textContent).toBe('Nov 3');
    expect(shipped.querySelector('.caelrik-timeline-content').textContent).toBe('By post <fast>.');
    expect(shipped.querySelector('.caelrik-timeline-marker').className).toBe('caelrik-timeline-marker caelrik-timeline-marker-info');
    expect(shipped.getAttribute('aria-current')).toBe('step');
    expect(shipped.classList.contains('is-new')).toBe(true);
    expect(list.querySelectorAll('[aria-current]')).toHaveLength(1);
    // An update replaces the event: the icon it does not send is gone.
    expect(list.querySelector('[data-key="ordered"] .caelrik-timeline-marker').innerHTML).toBe('');
    expect(status(list).getAttribute('role')).toBe('status');
    expect(status(list).textContent).toBe('New: Shipped');
    expect(changes[0].added.map((item) => item.dataset.key)).toEqual(['shipped']);
    expect(changes[0].updated.map((item) => item.dataset.key)).toEqual(['ordered', 'packed']);

    await jest.advanceTimersByTimeAsync(2000);
    await settle();
    expect(titles(list)).toEqual(['Ordered', 'Packed', 'Shipped', 'Delivered']);
    expect(list.querySelector('[data-key="delivered"] .caelrik-timeline-marker.has-text').textContent).toBe('✓');
    expect(list.querySelector('[aria-current]').dataset.key).toBe('delivered');
    expect(list.querySelector('[data-key="shipped"]').classList.contains('is-new')).toBe(false);
    expect(status(list).textContent).toBe('New: Delivered');

    // Done: it asks no more.
    await jest.advanceTimersByTimeAsync(10000);
    expect(global.fetch).toHaveBeenCalledTimes(2);
  });

  test('an update keeps the current step; a current key alone moves it and is said', async () => {
    global.fetch.mockReturnValue(new Promise(() => {}));
    const list = start('timeline-live');
    await timeline.update({ events: [{ key: 'packed', title: 'Packed and weighed' }] });
    expect(list.querySelector('[aria-current]').textContent).toContain('Packed and weighed');

    await timeline.update({ current: 'ordered' });
    expect(list.querySelector('[aria-current]').dataset.key).toBe('ordered');
    expect(status(list).textContent).toBe('Now: Ordered');

    await timeline.update({ current: null });
    expect(list.querySelector('[aria-current]')).toBeNull();

    await timeline.update({ current: 'packed' });
    await timeline.update({ events: [{ key: 'packed', title: 'Packed', current: false }] });
    expect(list.querySelector('[aria-current]')).toBeNull();
  });

  test('icons and HTML content from the server are cleaned of scripts', async () => {
    global.fetch.mockReturnValue(new Promise(() => {}));
    const list = start('timeline-live');
    await timeline.update({
      title: 'Signed',
      key: 'signed',
      icon: '<svg class="bi caelrik-icon" aria-hidden="true" onload="alert(1)"><path d="M0 0h1"/></svg>',
      html: '<p>By <b>Ada</b><img src=x onerror="alert(1)"><script>alert(1)</script></p>',
    });
    const signed = list.querySelector('[data-key="signed"]');
    expect(signed.querySelector('.caelrik-timeline-marker').classList.contains('has-icon')).toBe(true);
    expect(signed.querySelector('.caelrik-timeline-marker svg path')).not.toBeNull();
    expect(signed.innerHTML).not.toMatch(/onload|onerror|script/);
    expect(signed.querySelector('.caelrik-timeline-content b').textContent).toBe('Ada');
  });

  test('newest first: new events go on top, and the oldest go past the limit', async () => {
    const list = start('timeline-feed');
    await timeline.update([{ key: 'a3', title: 'Ada shared it' }, { key: 'a4', title: 'Ben commented' }]);
    expect(titles(list)).toEqual(['Ben commented', 'Ada shared it', 'Ada edited the report']);
    expect(status(list).textContent).toBe('New: Ada shared it New: Ben commented');

    await timeline.update([1, 2, 3, 4].map((n) => ({ key: `b${n}`, title: `Event ${n}` })));
    expect(titles(list)).toEqual(['Event 4', 'Event 3', 'Event 2']);
    expect(status(list).textContent).toBe('4 new events');
  });

  test('Caelrik.updateTimeline: the list takes its data event', async () => {
    const list = start('timeline-feed');
    list.dispatchEvent(new CustomEvent('caelrik:data', { detail: { title: 'Pushed', key: 'p' } }));
    await settle();
    expect(titles(list)[0]).toBe('Pushed');
  });

  test('a hidden page does not ask; it asks at once when it is shown again', async () => {
    global.fetch.mockReturnValue(answer({ events: [] }));
    let hidden = false;
    jest.spyOn(document, 'hidden', 'get').mockImplementation(() => hidden);
    start('timeline-live');
    await settle();
    expect(global.fetch).toHaveBeenCalledTimes(1);

    hidden = true;
    document.dispatchEvent(new Event('visibilitychange'));
    await jest.advanceTimersByTimeAsync(20000);
    expect(global.fetch).toHaveBeenCalledTimes(1);

    hidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
    await settle();
    expect(global.fetch).toHaveBeenCalledTimes(2);
    await jest.advanceTimersByTimeAsync(2000);
    expect(global.fetch).toHaveBeenCalledTimes(3);
  });

  test('a server that does not answer: a notice, and Try again follows it again', async () => {
    global.fetch.mockReturnValue(answer({}, false));
    const list = start('timeline-live');
    await settle();
    await jest.advanceTimersByTimeAsync(2000);
    await jest.advanceTimersByTimeAsync(2000);
    await settle();

    const notice = list.parentElement.querySelector('.caelrik-timeline-lost');
    expect(notice.textContent).toContain('The timeline could not be updated.');
    expect(status(list).textContent).toBe('The timeline could not be updated.');
    expect(global.fetch).toHaveBeenCalledTimes(3);

    global.fetch.mockReturnValue(answer({ events: [{ key: 'shipped', title: 'Shipped' }] }));
    notice.querySelector('button').click();
    await settle();
    expect(list.parentElement.querySelector('.caelrik-timeline-lost')).toBeNull();
    expect(document.activeElement).toBe(list);
    expect(titles(list)).toContain('Shipped');
  });
});

describe('an action that changes what a timeline shows', () => {
  test('its answer can add events to a timeline, or make it follow the server', async () => {
    document.body.innerHTML = '<form class="caelrik-action" action="/orders" method="post" data-caelrik-action="order">'
      + '<button type="submit">Order</button></form>';
    const trackTimeline = jest.fn();
    const events = [{ key: 'ordered', title: 'Ordered' }];
    await submitAction(document.querySelector('form'), {
      fetch: async () => ({
        ok: true,
        status: 202,
        headers: { get: () => 'application/json' },
        json: async () => ({ message: 'Ordered.', timeline: { id: 'order', url: '/orders/1042/events', events } }),
      }),
      notify: jest.fn(),
      trackTimeline,
    });
    expect(trackTimeline).toHaveBeenCalledWith('order', '/orders/1042/events', { stream: false, refresh: undefined, events });
  });

  test('trackTimeline adds the events, then follows the URL', async () => {
    jest.useFakeTimers();
    global.fetch = jest.fn().mockReturnValue(new Promise(() => {}));
    const list = loadFixture('timeline-feed');
    list.caelrik = initTimeline(list, readOptions(list));
    await trackTimeline('activity', '/activity', { events: [{ key: 'a9', title: 'Ben joined' }] });
    expect(titles(list)[0]).toBe('Ben joined');
    expect(global.fetch).toHaveBeenCalledWith('/activity', expect.anything());
    list.caelrik.stop();
    jest.useRealTimers();
    delete global.fetch;
  });
});
