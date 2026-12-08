// Timeline (Components\Timeline). A static one is HTML and CSS. A live one follows what
// happens on the server: it asks its url() every few seconds, or listens to its stream(), and
// each answer, like each Caelrik.updateTimeline(id, ...), brings events (TimelineEvent):
//
//   {"events": [{"key": "shipped", "title": "Shipped", "time": "Nov 3", "icon": "<svg…>", "current": true}]}
//
// An event whose key is shown is updated in place; a new one is added (at the top with
// newestFirst). {"current": "key"} moves the current step, {"done": true} stops following.
// Screen readers say the new events and the new current step through a status region. Each
// change fires `caelrik:timeline` on the list, with {added, updated, current} (elements).
import { init } from './core.js';
import { listen, poll } from './follow.js';

const LABELS = {
  added: 'New: {title}',
  addedMany: '{count} new events',
  current: 'Now: {title}',
  lost: 'The timeline could not be updated.',
  retry: 'Try again',
};
const COLORS = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark'];
// Above this many new events at once, screen readers hear their count, not each title.
const SAID = 3;

const text = (value) => (typeof value === 'string' || typeof value === 'number' ? String(value) : null);

// A link from data: relative, http or https (as Url::safe() in PHP), or null. The browser's
// own parser reads it, so "java	script:" is javascript: too.
export function safeUrl(url) {
  const value = text(url)?.trim();
  if (!value) {
    return null;
  }
  try {
    return ['http:', 'https:'].includes(new URL(value, document.baseURI).protocol) ? value : null;
  } catch {
    return null;
  }
}

// One event from data, or null when it has no title (a key alone may still move the
// current step through "current").
function readEvent(data) {
  if (data === null || typeof data !== 'object') {
    return null;
  }
  const title = text(data.title);
  const key = text(data.key);
  if (!title?.trim()) {
    return null;
  }
  const event = { title, key };
  for (const name of ['time', 'datetime', 'content', 'html', 'marker', 'icon']) {
    const value = text(data[name]);
    if (value !== null && value !== '') {
      event[name] = value;
    }
  }
  event.color = COLORS.includes(data.color) ? data.color : null;
  event.url = safeUrl(data.url);
  if (typeof data.current === 'boolean') {
    event.current = data.current;
  }
  return event;
}

// What an answer says: {events: [...], current, done}, an array of events, or one event.
export function readTimeline(data) {
  let list = [];
  const read = {};
  if (Array.isArray(data)) {
    list = data;
  } else if (data !== null && typeof data === 'object') {
    if (Array.isArray(data.events)) {
      list = data.events;
    } else if (data.title !== undefined) {
      list = [data];
    }
    if (data.current === null || text(data.current) !== null) {
      read.current = data.current === null ? null : text(data.current);
    }
    if (data.done === true) {
      read.done = true;
    }
  }
  read.events = list.map(readEvent).filter(Boolean);
  return read;
}

let purify = null;
// HTML from the server (the content of an event, its icon), cleaned of scripts.
const cleaner = async () => {
  purify ??= import('dompurify').then((module) => module.default);
  return purify;
};

export function initTimeline(element, options = {}) {
  const labels = { ...LABELS, ...options.labels };
  const level = Number(options.headingLevel);
  const titleTag = level >= 2 && level <= 6 ? `h${level}` : 'p';
  const newestFirst = Boolean(options.newestFirst);
  const limit = Number(options.limit) > 0 ? Math.floor(Number(options.limit)) : null;
  let following = null;
  let source = null;
  let queue = Promise.resolve();
  let notice = null;

  // Where screen readers hear the new events: after the list (an <ol> holds only items).
  const region = document.createElement('div');
  region.className = 'visually-hidden caelrik-timeline-status';
  region.id = `${element.id}-status`;
  region.setAttribute('role', 'status');
  element.after(region);

  const say = (message) => {
    if (message && region.textContent !== message) {
      region.textContent = message;
    }
  };

  const items = () => [...element.children].filter((child) => child.matches('li.caelrik-timeline-event'));
  const find = (key) => (key === null || key === undefined ? null : items().find((item) => item.dataset.key === key) ?? null);

  const setCurrent = (item) => {
    for (const shown of items()) {
      shown.classList.toggle('is-current', shown === item);
      if (shown === item) {
        shown.setAttribute('aria-current', 'step');
      } else {
        shown.removeAttribute('aria-current');
      }
    }
  };

  const build = (event, clean) => {
    const item = document.createElement('li');
    item.className = 'caelrik-timeline-event';
    if (event.key !== null) {
      item.dataset.key = event.key;
    }

    const marker = document.createElement('span');
    marker.className = 'caelrik-timeline-marker';
    marker.setAttribute('aria-hidden', 'true');
    if (event.color) {
      marker.classList.add(`caelrik-timeline-marker-${event.color}`);
    }
    if (event.icon) {
      marker.classList.add('has-icon');
      marker.innerHTML = clean(event.icon);
    } else if (event.marker) {
      marker.classList.add('has-text');
      marker.textContent = event.marker;
    }

    const body = document.createElement('div');
    body.className = 'caelrik-timeline-body';
    const title = document.createElement(titleTag);
    title.className = 'caelrik-timeline-title';
    if (event.url) {
      const link = document.createElement('a');
      link.href = event.url;
      link.textContent = event.title;
      title.append(link);
    } else {
      title.textContent = event.title;
    }
    body.append(title);
    if (event.datetime || event.time) {
      const time = document.createElement(event.datetime ? 'time' : 'p');
      time.className = 'caelrik-timeline-time';
      if (event.datetime) {
        time.dateTime = event.datetime;
      }
      time.textContent = event.time ?? event.datetime;
      body.append(time);
    }
    if (event.html || event.content) {
      const content = document.createElement('div');
      content.className = 'caelrik-timeline-content';
      if (event.html) {
        content.innerHTML = clean(event.html);
      } else {
        content.textContent = event.content;
      }
      body.append(content);
    }
    item.append(marker, body);
    return item;
  };

  const apply = async (data) => {
    const read = readTimeline(data);
    const clean = read.events.some((event) => event.html || event.icon)
      ? ((purifier) => (html) => purifier.sanitize(html))(await cleaner())
      : (html) => html;
    for (const item of element.querySelectorAll(':scope > .is-new')) {
      item.classList.remove('is-new');
    }
    const added = [];
    const updated = [];
    let current;
    // An update keeps the current step, unless the answer names another one.
    const moves = read.current !== undefined || read.events.some((event) => event.current === true);
    for (const event of read.events) {
      const shown = find(event.key);
      const item = build(event, clean);
      if (shown) {
        if (!moves && event.current === undefined && shown.classList.contains('is-current')) {
          event.current = true;
        }
        shown.replaceWith(item);
        updated.push(item);
      } else {
        if (newestFirst) {
          element.prepend(item);
        } else {
          element.append(item);
        }
        item.classList.add('is-new');
        added.push(item);
      }
      if (event.current === true) {
        current = item;
      } else if (event.current === false && shown?.classList.contains('is-current')) {
        current = null;
      }
    }
    if (read.current !== undefined) {
      current = read.current === null ? null : find(read.current) ?? current;
    }
    const before = element.querySelector(':scope > .is-current');
    if (current !== undefined) {
      setCurrent(current);
    }
    if (limit !== null) {
      const all = items();
      const extra = all.length - limit;
      if (extra > 0) {
        (newestFirst ? all.slice(-extra) : all.slice(0, extra)).forEach((item) => item.remove());
      }
    }

    const messages = [];
    if (added.length > SAID) {
      messages.push(labels.addedMany.replace('{count}', String(added.length)));
    } else {
      for (const item of added) {
        messages.push(labels.added.replace('{title}', item.querySelector('.caelrik-timeline-title').textContent));
      }
    }
    if (current && current !== before && !added.includes(current)) {
      messages.push(labels.current.replace('{title}', current.querySelector('.caelrik-timeline-title').textContent));
    }
    say(messages.join(' '));

    if (read.done) {
      stop();
    }
    if (added.length || updated.length || current !== undefined) {
      element.dispatchEvent(new CustomEvent('caelrik:timeline', {
        bubbles: true,
        detail: { added, updated, current: element.querySelector(':scope > .is-current') },
      }));
    }
  };

  // Changes come one after the other, in the order given.
  const update = (data) => {
    queue = queue.then(() => apply(data)).catch((error) => {
      console.error(`Caelrik: the timeline #${element.id} could not take this update`, error);
    });
    return queue;
  };

  const stop = () => {
    following?.();
    following = null;
  };

  const hideNotice = () => {
    notice?.remove();
    notice = null;
  };

  // The server does not answer: a notice under the list, with a button to try again.
  const lose = (error) => {
    console.error(`Caelrik: lost the timeline #${element.id}`, error);
    stop();
    if (!notice) {
      notice = document.createElement('p');
      notice.className = 'caelrik-timeline-lost';
      const message = document.createElement('span');
      message.textContent = labels.lost;
      const retry = document.createElement('button');
      retry.type = 'button';
      retry.className = 'btn btn-sm btn-link caelrik-timeline-retry';
      retry.textContent = labels.retry;
      retry.addEventListener('click', () => {
        // The button goes: focus stays on the list it updates.
        element.tabIndex = -1;
        element.focus();
        track(source?.url, { stream: source?.stream, refresh: source?.refresh });
      });
      notice.append(message, ' ', retry);
      region.after(notice);
    }
    say(labels.lost);
  };

  // Follows a URL (asked every refresh seconds) or a stream of events.
  const track = (url, { stream = false, refresh = options.refresh ?? 5 } = {}) => {
    stop();
    hideNotice();
    if (!url) {
      return;
    }
    source = { url, stream, refresh };
    const handlers = { receive: update, lose };
    following = stream
      ? listen(element, url, handlers)
      : poll(element, url, Math.max(Number(refresh) || 5, 1), handlers);
  };

  element.addEventListener('caelrik:data', (event) => update(event.detail));

  if (options.stream) {
    track(options.stream, { stream: true });
  } else if (options.url) {
    track(options.url, { refresh: options.refresh });
  }

  return { update, track, stop };
}

// Caelrik.trackTimeline('order', '/orders/1042/events', {stream: true}): the timeline follows
// that URL, once its script has started; {events: [...]} adds those events first.
export async function trackTimeline(target, url, options = {}) {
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
  if (options.events) {
    await instance.update?.({ events: options.events });
  }
  if (url) {
    instance.track?.(url, options);
  }
  return instance;
}
