import { jest } from '@jest/globals';
import { initProgress, percentOf, readProgress } from '../../resources/js/progress.js';
import { submitAction } from '../../resources/js/action.js';
import { readOptions } from '../../resources/js/core.js';
import { loadFixture } from './helpers.js';

const answer = (body, ok = true) => Promise.resolve({ ok, status: ok ? 200 : 500, json: () => Promise.resolve(body) });
// Lets the awaited fetch and json() settle.
const settle = async () => {
  for (let i = 0; i < 5; i += 1) {
    await Promise.resolve();
  }
};

describe('progress answers', () => {
  test('a number, or its value, max, status and state; anything else is left out', () => {
    expect(readProgress(40)).toEqual({ value: 40 });
    expect(readProgress('12.5')).toEqual({ value: 12.5 });
    expect(readProgress('')).toEqual({});
    expect(readProgress({
      value: '3', max: 12, status: 'Page 3 of 12', state: 'running',
    })).toEqual({
      value: 3, max: 12, status: 'Page 3 of 12', state: 'running',
    });
    expect(readProgress({ value: null })).toEqual({ value: null });
    expect(readProgress({ value: 'many', max: 0, state: 'paused', status: 4 })).toEqual({});
    expect(readProgress(null)).toEqual({});
    expect(percentOf(3, 12)).toBe(25);
    expect(percentOf(250, 100)).toBe(100);
  });
});

describe('a progress that follows an operation', () => {
  let root;
  let progress;
  const byId = (id) => document.getElementById(id);
  const start = (id) => initProgress(byId(id), readOptions(byId(id)));

  beforeEach(() => {
    jest.useFakeTimers();
    root = loadFixture('progress').parentElement;
    global.fetch = jest.fn();
    jest.spyOn(console, 'error').mockImplementation(() => {});
  });

  afterEach(() => {
    progress?.stop();
    jest.useRealTimers();
    jest.restoreAllMocks();
    delete global.fetch;
  });

  test('asks its URL every refresh seconds, moves and says the status, then stops when done', async () => {
    const events = [];
    root.addEventListener('caelrik:progress', (event) => events.push(event.detail));
    global.fetch
      .mockReturnValueOnce(answer({ value: 3, max: 12, status: 'Page 3 of 12' }))
      .mockReturnValueOnce(answer({ value: 9, status: 'Page 9 of 12' }))
      .mockReturnValueOnce(answer({ state: 'done' }));
    progress = start('export');
    await settle();

    expect(global.fetch).toHaveBeenCalledWith('/jobs/42', expect.objectContaining({ cache: 'no-store' }));
    const bar = byId('export-bar');
    expect([bar.value, bar.max]).toEqual([3, 12]);
    expect(byId('export').querySelector('.caelrik-progress-value').textContent).toBe('25%');
    expect(byId('export-status').textContent).toBe('Page 3 of 12');

    jest.advanceTimersByTime(500);
    await settle();
    expect(bar.value).toBe(9);
    expect(byId('export-status').textContent).toBe('Page 9 of 12');

    jest.advanceTimersByTime(500);
    await settle();
    // Done: full, with its label as status, and no more questions.
    expect(bar.value).toBe(12);
    expect(byId('export').classList.contains('is-done')).toBe(true);
    expect(byId('export-status').textContent).toBe('Ready');
    expect(progress.state).toBe('done');
    jest.advanceTimersByTime(5000);
    await settle();
    expect(global.fetch).toHaveBeenCalledTimes(3);
    expect(events.map((event) => [event.percent, event.state])).toEqual([[25, 'running'], [75, 'running'], [100, 'done']]);
  });

  test('a failed operation turns it red with the server\'s reason; a lost endpoint fails after three misses', async () => {
    global.fetch.mockReturnValueOnce(answer({ state: 'failed', status: 'The disk is full.' }));
    progress = start('export');
    await settle();
    expect(byId('export').classList.contains('is-failed')).toBe(true);
    expect(byId('export-status').textContent).toBe('The disk is full.');

    // Started again: one miss is forgiven, three in a row are not.
    global.fetch.mockReset();
    global.fetch
      .mockReturnValueOnce(answer({}, false))
      .mockReturnValueOnce(answer({ value: 5 }))
      .mockReturnValue(answer({}, false));
    progress.track('/jobs/43');
    await settle();
    expect(byId('export').classList.contains('is-failed')).toBe(false);
    for (let i = 0; i < 4; i += 1) {
      jest.advanceTimersByTime(1000);
      await settle();
    }
    expect(byId('export-bar').value).toBe(5);
    expect(byId('export').classList.contains('is-failed')).toBe(true);
    expect(byId('export-status').textContent).toBe('The progress could not be loaded.');
    const calls = global.fetch.mock.calls.length;
    jest.advanceTimersByTime(5000);
    await settle();
    expect(global.fetch).toHaveBeenCalledTimes(calls);
  });

  test('a stream moves the circle with each event and is closed when done', () => {
    const sources = [];
    global.EventSource = class {
      static CLOSED = 2;

      constructor(url) {
        this.url = url;
        this.listeners = {};
        this.closed = false;
        sources.push(this);
      }

      addEventListener(type, listener) {
        this.listeners[type] = listener;
      }

      close() {
        this.closed = true;
      }

      send(data) {
        this.listeners.message({ data: JSON.stringify(data) });
      }
    };
    progress = start('import');
    const [source] = sources;
    expect(source.url).toBe('/jobs/7/events');
    const dial = byId('import').querySelector('.caelrik-progress-dial');
    expect(byId('import').classList.contains('is-indeterminate')).toBe(true);

    source.send({ value: 30, status: 'Reading rows' });
    expect(dial.getAttribute('aria-valuenow')).toBe('30');
    expect(dial.getAttribute('aria-valuetext')).toBe('30%');
    expect(byId('import').querySelector('.caelrik-progress-arc').getAttribute('stroke-dasharray')).toBe('30 100');
    expect(byId('import').classList.contains('is-indeterminate')).toBe(false);
    expect(byId('import-status').textContent).toBe('Reading rows');

    source.send({ state: 'done' });
    expect(dial.getAttribute('aria-valuenow')).toBe('100');
    expect(byId('import-status').textContent).toBe('Done');
    expect(source.closed).toBe(true);
    delete global.EventSource;
  });

  test('a script moves a progress without a URL, and its first status makes the status region', () => {
    progress = start('upload');
    byId('upload').dispatchEvent(new CustomEvent('caelrik:data', { detail: { value: 30, status: '30 of 40 files' } }));
    expect(byId('upload-bar').value).toBe(30);
    const region = byId('upload-status');
    expect(region.getAttribute('role')).toBe('status');
    expect(region.textContent).toBe('30 of 40 files');
    expect(byId('upload-bar').getAttribute('aria-describedby')).toBe('upload-status');

    // null: indeterminate again.
    progress.update({ value: null });
    expect(byId('upload-bar').hasAttribute('value')).toBe(false);
    expect(global.fetch).not.toHaveBeenCalled();
  });
});

describe('an action that starts an operation', () => {
  test('its answer can name the progress that follows the operation', async () => {
    document.body.innerHTML = '<form class="caelrik-action" action="/jobs" method="post" data-caelrik-action="export">'
      + '<button type="submit">Export</button></form>';
    const trackProgress = jest.fn();
    await submitAction(document.querySelector('form'), {
      fetch: async () => ({
        ok: true,
        status: 202,
        headers: { get: () => 'application/json' },
        json: async () => ({ message: 'The export started.', progress: { id: 'export', url: '/jobs/42' } }),
      }),
      notify: jest.fn(),
      trackProgress,
    });
    expect(trackProgress).toHaveBeenCalledWith('export', '/jobs/42', { stream: false });
  });
});
