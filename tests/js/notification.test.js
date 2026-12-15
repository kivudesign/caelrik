import {
  buildToastConfig,
  durationFor,
  pausableTimer,
  uncoverScroll,
  toastFor,
} from '../../resources/js/notification-config.js';
import axe from 'axe-core';
import { readOptions } from '../../resources/js/core.js';
import { loadFixture } from './helpers.js';

describe('notification config', () => {
  test('a toast is its type and its text', () => {
    expect(toastFor('error', '<b>x</b>')).toEqual({ type: 'error', message: '<b>x</b>' });
    expect(() => toastFor('fatal', 'x')).toThrow(TypeError);
  });

  test('errors stay until dismissed and can always be dismissed', () => {
    const config = buildToastConfig({ duration: 3000, errorDuration: 0, dismissible: false, position: { x: 'center', y: 'bottom' } });
    const types = Object.fromEntries(config.types.map((type) => [type.type, type]));

    expect(config.position).toEqual({ x: 'center', y: 'bottom' });
    expect(config.dismissLabel).toBe('Dismiss notification');
    expect(types.success).toMatchObject({ duration: 3000, dismissible: false, color: 'success' });
    expect(types.error).toMatchObject({ duration: 0, dismissible: true, color: 'danger' });
    expect(buildToastConfig({ labels: { dismiss: 'Fermer' } }).dismissLabel).toBe('Fermer');
  });
});

describe('uncoverScroll', () => {
  const rect = (left, top, width, height) => ({
    left, top, width, height, right: left + width, bottom: top + height,
  });
  const toasts = [rect(900, 20, 360, 60), rect(900, 90, 360, 60)]; // top-right stack, down to 150

  test('scrolls up so a covered element lands below the toasts', () => {
    expect(uncoverScroll(rect(1000, 40, 40, 30), toasts)).toBe(-(150 - 40 + 8));
  });

  test('leaves elements alone when less than half is covered, or nothing is', () => {
    expect(uncoverScroll(rect(840, 40, 100, 30), toasts)).toBe(0); // 40% under the toast
    expect(uncoverScroll(rect(100, 40, 100, 30), toasts)).toBe(0);
    expect(uncoverScroll(rect(1000, 400, 40, 30), toasts)).toBe(0);
    expect(uncoverScroll(rect(1000, 40, 40, 30), [])).toBe(0);
  });

  test('scrolls down for toasts at the bottom', () => {
    const bottom = [rect(900, 600, 360, 80)];
    expect(uncoverScroll(rect(1000, 620, 40, 30), bottom, { y: 'bottom' })).toBe(650 - 600 + 8);
  });
});

describe('pausableTimer', () => {
  test('pausing keeps the remaining time', () => {
    let now = 0;
    const timers = [];
    const clock = {
      set: (callback, ms) => timers.push({ callback, at: now + ms }) - 1,
      clear: (id) => { timers[id] = null; },
      now: () => now,
    };
    const expired = jest.fn();
    const timer = pausableTimer(1000, expired, clock);

    now = 400;
    timer.pause();
    timer.pause();
    now = 5000;
    timer.resume();
    expect(timers.filter(Boolean)).toEqual([{ callback: expired, at: 5600 }]);
  });

  test('durationFor uses the type, then the default', () => {
    const config = buildToastConfig({ duration: 3000 });
    expect(durationFor(config, 'success')).toBe(3000);
    expect(durationFor(config, 'error')).toBe(0);
  });
});

describe('notification integration', () => {
  let initNotification;
  let notify;

  beforeEach(async () => {
    jest.useFakeTimers();
    jest.resetModules();
    ({ initNotification, notify } = await import('../../resources/js/notification.js'));
  });

  afterEach(() => {
    jest.useRealTimers();
    document.querySelectorAll('.caelrik-toasts, .caelrik-toast-announcer').forEach((node) => node.remove());
  });

  const gone = (type) => document.querySelector(`.caelrik-toast-${type}`) === null;

  test('shows flash messages as text, on Bootstrap toasts, and announces them', () => {
    const element = loadFixture('notification');
    initNotification(element, readOptions(element));

    const container = document.querySelector('.caelrik-toasts');
    expect(container.classList).toContain('toast-container');
    expect(container.classList).toContain('position-fixed');
    const messages = [...document.querySelectorAll('.caelrik-toast-message')].map((node) => node.textContent);
    expect(messages).toEqual(['Profile saved.', 'Tom & Jerry <img src=x onerror="window.pwned=1">', 'Disk almost full.']);
    expect(document.querySelector('.caelrik-toast img')).toBeNull();
    expect(window.pwned).toBeUndefined();
    expect(document.querySelector('.caelrik-toast').classList).toContain('toast');
    expect(document.querySelector('.caelrik-toast svg').getAttribute('aria-hidden')).toBe('true');

    const [polite, assertive] = document.querySelectorAll('.caelrik-toast-announcer');
    expect(polite.getAttribute('aria-live')).toBe('polite');
    expect(polite.textContent).toBe('Disk almost full.');
    expect(assertive.getAttribute('aria-live')).toBe('assertive');
    expect(assertive.textContent).toBe('Tom & Jerry <img src=x onerror="window.pwned=1">');
    // The toasts are not live regions: nothing is read twice.
    expect(document.querySelector('.caelrik-toasts [aria-live], .caelrik-toasts [role]')).toBeNull();
  });

  test('errors are dismissible and not removed by the timer', () => {
    const element = loadFixture('notification');
    initNotification(element, readOptions(element));

    jest.advanceTimersByTime(60000);

    expect(gone('success')).toBe(true);
    expect(gone('warning')).toBe(true);
    expect(gone('error')).toBe(false);
    const dismiss = document.querySelector('.caelrik-toast-error .btn-close');
    expect(dismiss.getAttribute('aria-label')).toBe('Dismiss notification');

    dismiss.click();
    jest.advanceTimersByTime(400);
    expect(gone('error')).toBe(true);
  });

  test('a toast waits while hovered or focused, then closes after the time left', () => {
    notify('success', 'Saved.');
    const toast = document.querySelector('.caelrik-toast-success');
    const leaving = () => toast.classList.contains('caelrik-toast-leaving');

    jest.advanceTimersByTime(3000);
    toast.dispatchEvent(new MouseEvent('mouseenter'));
    jest.advanceTimersByTime(20000);
    expect(leaving()).toBe(false);

    toast.querySelector('.btn-close').dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    toast.dispatchEvent(new MouseEvent('mouseleave'));
    jest.advanceTimersByTime(20000);
    expect(leaving()).toBe(false); // still focused

    toast.querySelector('.btn-close').dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    jest.advanceTimersByTime(1900);
    expect(leaving()).toBe(false);
    jest.advanceTimersByTime(200);
    expect(leaving()).toBe(true); // 5 s in total, pauses excluded
    jest.advanceTimersByTime(400);
    expect(toast.isConnected).toBe(false);
  });

  test('the same message twice is announced twice', () => {
    notify('info', 'Copied.');
    const polite = document.querySelector('.caelrik-toast-announcer');
    const first = polite.firstChild;
    notify('info', 'Copied.');
    expect(polite.firstChild).not.toBe(first);
    expect(polite.textContent).toBe('Copied.');
  });

  test('toasts without a dismiss button, at the bottom left', async () => {
    const { initNotification: init } = await import('../../resources/js/notification.js');
    init(document.createElement('div'), {
      dismissible: false, position: { x: 'left', y: 'bottom' }, messages: [{ type: 'info', message: 'Hi.' }],
    });
    expect(document.querySelector('.caelrik-toasts').className).toContain('start-0 bottom-0');
    expect(document.querySelector('.caelrik-toast-info .btn-close')).toBeNull();
  });

  test('rendered toasts have no WCAG 2.1 A/AA violations', async () => {
    jest.useRealTimers();
    const element = loadFixture('notification');
    initNotification(element, readOptions(element));

    const results = await axe.run(document.body, {
      runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
      rules: { 'color-contrast': { enabled: false } },
    });

    expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
  });

  test('Caelrik.notify works without a Notification component on the page', () => {
    document.body.innerHTML = '<main></main>';

    const toast = notify('success', 'Saved <again>');

    expect(toast.querySelector('.caelrik-toast-message').textContent).toBe('Saved <again>');
  });
});
