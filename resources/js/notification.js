// Toasts on Bootstrap's markup and styles (.toast-container, .toast, .btn-close), with no
// library and without Bootstrap's script: Caelrik places, announces, times and removes them.
//
// - Messages are text (textContent), never HTML.
// - A live region announces each one: politely, and assertively for errors. The toasts
//   themselves are not live regions, so nothing is read twice.
// - A toast waits while the pointer or keyboard focus is on it (WCAG 2.2.1), errors stay
//   until dismissed, and the dismiss button has a name (WCAG 4.1.2).
// - Keyboard focus behind the toasts is scrolled into the clear (WCAG 2.4.11).
import {
  buildToastConfig, pausableTimer, toastFor, typeOf, uncoverScroll,
} from './notification-config.js';

// Bootstrap Icons (MIT): check-circle-fill, x-circle-fill, info-circle-fill,
// exclamation-triangle-fill. Each type has its own, so the color is not the only sign of it.
const ICONS = {
  success: 'M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z',
  error: 'M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0M5.354 4.646a.5.5 0 1 0-.708.708L7.293 8l-2.647 2.646a.5.5 0 0 0 .708.708L8 8.707l2.646 2.647a.5.5 0 0 0 .708-.708L8.707 8l2.647-2.646a.5.5 0 0 0-.708-.708L8 7.293z',
  info: 'M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16m.93-9.412-1 4.705c-.07.34.029.533.304.533.194 0 .487-.07.686-.246l-.088.416c-.287.346-.92.598-1.465.598-.703 0-1.002-.422-.808-1.319l.738-3.468c.064-.293.006-.399-.287-.47l-.451-.081.082-.381 2.29-.287zM8 5.5a1 1 0 1 1 0-2 1 1 0 0 1 0 2',
  warning: 'M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5m.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2',
};

// The container's place: Bootstrap's position utilities.
const PLACES = {
  x: { left: ['start-0'], center: ['start-50', 'translate-middle-x'], right: ['end-0'] },
  y: { top: ['top-0'], bottom: ['bottom-0'] },
};

// How long a leaving toast fades before it is removed, at most: transitionend does not
// come when the user asks for less motion (no transition).
const LEAVE_MS = 400;

let shared = null;

function make(tag, className, attributes = {}) {
  const node = document.createElement(tag);
  node.className = className;
  for (const [name, value] of Object.entries(attributes)) {
    node.setAttribute(name, value);
  }
  return node;
}

function icon(type) {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('class', 'caelrik-toast-icon');
  svg.setAttribute('viewBox', '0 0 16 16');
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('focusable', 'false');
  const path = svg.appendChild(document.createElementNS('http://www.w3.org/2000/svg', 'path'));
  path.setAttribute('d', ICONS[type]);
  return svg;
}

// Fades a toast out, then removes it.
function leave(toast) {
  if (toast.classList.contains('caelrik-toast-leaving')) {
    return;
  }
  toast.classList.add('caelrik-toast-leaving', 'showing');
  let removed = false;
  const remove = () => {
    if (!removed) {
      removed = true;
      toast.remove();
    }
  };
  toast.addEventListener('transitionend', remove, { once: true });
  setTimeout(remove, LEAVE_MS);
}

// Closes a toast after its time, waiting while the pointer or keyboard focus is on it.
function leaveWhenUnused(toast, duration) {
  const timer = pausableTimer(duration, () => leave(toast));
  let hovered = false;
  let focused = false;
  const update = () => (hovered || focused ? timer.pause() : timer.resume());
  toast.addEventListener('mouseenter', () => { hovered = true; update(); });
  toast.addEventListener('mouseleave', () => { hovered = false; update(); });
  toast.addEventListener('focusin', () => { focused = true; update(); });
  toast.addEventListener('focusout', (event) => {
    focused = toast.contains(event.relatedTarget);
    update();
  });
}

// Toasts float over the page: when keyboard focus lands on an element behind them
// (after the browser's own scrolling), scroll it into the clear (WCAG 2.4.11). At the
// page's edge, where the scroll falls short, the toasts move to the other edge of the
// screen until focus goes elsewhere. Mouse focus is left alone, so clicks never make the
// page jump.
function keepFocusInTheClear(container, y) {
  const covering = (target) => uncoverScroll(
    target.getBoundingClientRect(),
    [...container.querySelectorAll('.caelrik-toast:not(.caelrik-toast-leaving)')]
      .map((toast) => toast.getBoundingClientRect()),
    { y },
  );
  document.addEventListener('focusin', (event) => {
    const target = event.target;
    if (!(target instanceof Element) || container.contains(target)) {
      return;
    }
    requestAnimationFrame(() => {
      if (document.activeElement !== target || !target.matches(':focus-visible')) {
        return;
      }
      container.classList.remove('caelrik-toasts-moved');
      const delta = covering(target);
      if (delta !== 0) {
        window.scrollBy({ top: delta, behavior: 'instant' });
        container.classList.toggle('caelrik-toasts-moved', covering(target) !== 0);
      }
    });
  });
}

function create(options) {
  const config = buildToastConfig(options);
  const { x, y } = config.position;
  const container = make('div', [
    'toast-container', 'position-fixed', 'p-3', 'caelrik-toasts', ...PLACES.x[x] ?? PLACES.x.right, ...PLACES.y[y] ?? PLACES.y.top,
  ].join(' '));
  // Read by screen readers as each toast comes: a new paragraph each time, so the same
  // message twice is announced twice.
  const polite = make('div', 'visually-hidden caelrik-toast-announcer', { 'aria-live': 'polite', 'aria-atomic': 'true' });
  const assertive = make('div', 'visually-hidden caelrik-toast-announcer', { 'aria-live': 'assertive', 'aria-atomic': 'true' });
  document.body.append(container, polite, assertive);
  keepFocusInTheClear(container, y);

  return {
    container,
    open({ type, message }) {
      const settings = typeOf(config, type);
      const toast = make('div', `toast fade showing show caelrik-toast caelrik-toast-${type}`);
      const row = toast.appendChild(make('div', 'd-flex align-items-start'));
      const body = row.appendChild(make('div', 'toast-body d-flex gap-2 align-items-start'));
      body.append(icon(type), make('span', 'caelrik-toast-message'));
      body.lastChild.textContent = message;
      if (settings.dismissible) {
        const button = row.appendChild(make('button', 'btn-close me-2 mt-2 caelrik-toast-dismiss', {
          type: 'button',
          'aria-label': config.dismissLabel,
        }));
        button.addEventListener('click', () => leave(toast));
      }
      container.append(toast);
      // Fades in: Bootstrap's .showing hides it until the next frame.
      requestAnimationFrame(() => toast.classList.remove('showing'));

      const announcer = type === 'error' ? assertive : polite;
      announcer.replaceChildren(make('p', 'm-0'));
      announcer.firstChild.textContent = message;

      if (settings.duration > 0) {
        leaveWhenUnused(toast, settings.duration);
      }
      return toast;
    },
  };
}

// One set of toasts per page: the first Notification component configures it.
export function initNotification(element, options) {
  shared ??= create(options);
  for (const { type, message } of options.messages ?? []) {
    shared.open(toastFor(type, message));
  }
  return shared.container;
}

// Caelrik.notify(type, message): for AJAX responses and other client-side events. It returns
// the toast.
export function notify(type, message) {
  const toast = toastFor(type, message);
  shared ??= create({});
  return shared.open(toast);
}
