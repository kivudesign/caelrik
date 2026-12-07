// Progress (Components\Progress) that follows an operation on the server as it runs: it asks
// its url() every few seconds, or listens to its stream() (Server-Sent Events), until the
// operation is done or has failed. Each answer, and each Caelrik.updateProgress(id, ...):
//
//   {"value": 40, "max": 120, "status": "Page 40 of 120", "state": "running"}
//
// every key optional: a value of null makes it indeterminate again; "done" fills it, "failed"
// turns it red. The status line is a status region: screen readers say each new status (and
// "Done"), not each new value. Each change fires `caelrik:progress` on the element, with
// {value, max, percent, status, state}.
import { init } from './core.js';
import { listen, poll } from './follow.js';

const LABELS = { done: 'Done', failed: 'Failed', lost: 'The progress could not be loaded.' };
const STATES = ['running', 'done', 'failed'];

// What an answer says: 40, "40", or {value, max, status, state}; anything else is left out.
export function readProgress(data) {
  if (typeof data === 'number' || typeof data === 'string') {
    const value = Number(data);
    return data !== '' && Number.isFinite(value) ? { value } : {};
  }
  if (data === null || typeof data !== 'object') {
    return {};
  }
  const read = {};
  if (data.value === null) {
    read.value = null;
  } else if (data.value !== undefined && data.value !== '' && Number.isFinite(Number(data.value))) {
    read.value = Number(data.value);
  }
  if (typeof data.max === 'number' || typeof data.max === 'string') {
    const max = Number(data.max);
    if (data.max !== '' && max > 0 && Number.isFinite(max)) {
      read.max = max;
    }
  }
  if (typeof data.status === 'string') {
    read.status = data.status;
  }
  if (STATES.includes(data.state)) {
    read.state = data.state;
  }
  return read;
}

export function percentOf(value, max) {
  return Math.round((Math.min(Math.max(value, 0), max) / max) * 100);
}

// A number as PHP writes it (Progress::number()): 2, 2.5, no trailing zeros.
const number = (value) => String(Number(value.toFixed(4)));

export function initProgress(element, options = {}) {
  const labels = { ...LABELS, ...options.labels };
  const bar = element.querySelector('progress.caelrik-progress-bar');
  const dial = element.querySelector('.caelrik-progress-dial');
  const arc = element.querySelector('.caelrik-progress-arc');
  const shown = element.querySelector('.caelrik-progress-value');
  let max = Number(options.max) > 0 ? Number(options.max) : 100;
  let value = null;
  if (bar?.hasAttribute('value')) {
    value = Number(bar.value);
  } else if (dial?.hasAttribute('aria-valuenow')) {
    value = Number(dial.getAttribute('aria-valuenow'));
  }
  let state = 'running';
  let following = null;

  // The status region, made when a script gives the first status of a progress rendered
  // without one.
  const statusRegion = () => {
    let region = element.querySelector('.caelrik-progress-status');
    if (!region) {
      region = document.createElement('div');
      region.className = 'caelrik-progress-status';
      region.id = `${element.id}-status`;
      region.setAttribute('role', 'status');
      element.append(region);
      (bar ?? dial)?.setAttribute('aria-describedby', region.id);
    }
    return region;
  };

  const draw = () => {
    if (value === null) {
      bar?.removeAttribute('value');
      if (bar) {
        bar.textContent = '';
      }
      ['aria-valuemin', 'aria-valuemax', 'aria-valuenow', 'aria-valuetext'].forEach((name) => dial?.removeAttribute(name));
      arc?.setAttribute('stroke-dasharray', '25 100');
      element.classList.toggle('is-indeterminate', Boolean(dial));
      if (shown) {
        shown.textContent = '';
      }
      return;
    }
    const percent = percentOf(value, max);
    const clamped = Math.min(Math.max(value, 0), max);
    if (bar) {
      bar.max = max;
      bar.value = clamped;
      bar.textContent = `${percent}%`;
    }
    if (dial) {
      dial.setAttribute('aria-valuemin', '0');
      dial.setAttribute('aria-valuemax', number(max));
      dial.setAttribute('aria-valuenow', number(clamped));
      dial.setAttribute('aria-valuetext', `${percent}%`);
      arc?.setAttribute('stroke-dasharray', `${percent} 100`);
      element.classList.remove('is-indeterminate');
    }
    if (shown) {
      shown.textContent = `${percent}%`;
    }
  };

  const stop = () => {
    following?.();
    following = null;
  };

  const update = (data) => {
    const read = readProgress(data);
    if (Object.keys(read).length === 0) {
      return;
    }
    if (read.max !== undefined) {
      max = read.max;
    }
    if (read.value !== undefined) {
      value = read.value;
    }
    if (read.state) {
      state = read.state;
    } else if (read.value !== undefined) {
      // A value given after the end starts it again.
      state = 'running';
    }
    if (state === 'done') {
      value = max;
    }
    draw();
    element.classList.toggle('is-done', state === 'done');
    element.classList.toggle('is-failed', state === 'failed');
    const status = read.status ?? { done: labels.done, failed: labels.failed }[read.state];
    if (status !== undefined) {
      const region = statusRegion();
      // The same text again is not said again.
      if (region.textContent !== status) {
        region.textContent = status;
      }
    }
    if (state !== 'running') {
      stop();
    }
    element.dispatchEvent(new CustomEvent('caelrik:progress', {
      bubbles: true,
      detail: {
        value, max, percent: value === null ? null : percentOf(value, max), status: status ?? null, state,
      },
    }));
  };

  const lose = (error) => {
    console.error(`Caelrik: lost the progress of #${element.id}`, error);
    update({ state: 'failed', status: labels.lost });
  };

  // Follows an operation: a URL asked every refresh seconds, or a stream of events.
  const track = (url, { stream = false, refresh = options.refresh ?? 1 } = {}) => {
    stop();
    if (!url) {
      return;
    }
    if (state !== 'running') {
      update({ state: 'running', value: null });
    }
    const handlers = { receive: update, lose };
    following = stream
      ? listen(element, url, handlers)
      : poll(element, url, Math.max(Number(refresh) || 1, 0.25), handlers);
  };

  element.addEventListener('caelrik:data', (event) => update(event.detail));

  if (options.stream) {
    track(options.stream, { stream: true });
  } else if (options.url) {
    track(options.url, { refresh: options.refresh });
  }

  return {
    update, track, stop, get state() { return state; },
  };
}

// Caelrik.trackProgress('export', '/jobs/42', {stream: true}): the progress follows that
// operation, once its script has started.
export async function trackProgress(target, url, options = {}) {
  const element = typeof target === 'string' ? document.getElementById(target) : target;
  if (!element) {
    return null;
  }
  await init(element);
  const instance = element.caelrik && element.caelrik !== true
    ? element.caelrik
    : await new Promise((resolve) => {
      element.addEventListener('caelrik:ready', (event) => resolve(event.detail.instance), { once: true });
    });
  instance.track?.(url, options);
  return instance;
}
