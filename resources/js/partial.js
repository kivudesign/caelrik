// Links that update one element of the page (Action::ajax(), Chart::ajax()): the link's page is
// fetched in the background, and the element with the target's id in the answer takes the place
// of the page's. The address bar follows the link, and Back and Forward bring the element back
// as it was. The request says which element it is for (X-Caelrik-Target), so a server may answer
// with that element alone. When anything goes wrong, the link is followed as usual.
import { init } from './core.js';

const STATE_KEY = 'caelrikAjax';

// One status region for the page: what was updated is said once it is there.
function announce(text) {
  if (!text) {
    return;
  }
  let status = document.getElementById('caelrik-ajax-status');
  if (!status) {
    status = document.createElement('div');
    status.id = 'caelrik-ajax-status';
    status.className = 'visually-hidden';
    status.setAttribute('role', 'status');
    document.body.append(status);
  }
  // Cleared first, so the same words said twice are read twice.
  status.textContent = '';
  setTimeout(() => { status.textContent = text; }, 50);
}

// The components of an element that goes: an ECharts instance is let go of.
function dispose(element) {
  for (const component of [element, ...element.querySelectorAll('[data-caelrik]')]) {
    if (typeof component.caelrik?.dispose === 'function') {
      component.caelrik.dispose();
    }
  }
}

// The element with this id in an answer: a whole page, or the element alone. Its scripts are
// left out: the page's own bundle starts its components.
export function pickElement(html, id) {
  const answer = new DOMParser().parseFromString(html, 'text/html');
  const fresh = answer.getElementById(id);
  if (!fresh) {
    return null;
  }
  fresh.querySelectorAll('script').forEach((script) => script.remove());
  return fresh;
}

// Fetches `url` and puts the element `id` of its answer in the place of the page's. Resolves to
// the new element, or null when it could not (then nothing has changed).
export async function updatePart(id, url) {
  const target = document.getElementById(id);
  if (!target) {
    return null;
  }
  target.setAttribute('aria-busy', 'true');
  try {
    const response = await fetch(String(url), {
      headers: { Accept: 'text/html', 'X-Caelrik-Target': id },
      credentials: 'same-origin',
    });
    const fresh = response.ok ? pickElement(await response.text(), id) : null;
    if (!fresh) {
      return null;
    }
    const next = document.importNode(fresh, true);
    dispose(target);
    target.replaceWith(next);
    await init(next);
    next.dispatchEvent(new CustomEvent('caelrik:updated', { bubbles: true, detail: { url: String(url) } }));
    announce(next.getAttribute('data-caelrik-updated'));
    return next;
  } catch {
    return null;
  } finally {
    target.removeAttribute('aria-busy');
  }
}

// Where a link leads: its href; a period link (data-caelrik-param) sets its parameter in the
// page's current address instead, which keeps the other parameters chosen since it was drawn.
export function linkUrl(link) {
  const param = link.getAttribute('data-caelrik-param');
  if (!param) {
    return new URL(link.href, window.location.href);
  }
  const url = new URL(window.location.href);
  url.searchParams.set(param, link.getAttribute('data-caelrik-period') ?? '');
  url.hash = '';
  return url;
}

export async function followLink(link) {
  const id = link.getAttribute('data-caelrik-ajax');
  const url = linkUrl(link);
  // Where the focus was: a link of the updated element gets it back in the new one.
  const inside = document.getElementById(id)?.contains(link) ?? false;
  const href = link.getAttribute('href');
  const period = link.getAttribute('data-caelrik-period');

  const next = await updatePart(id, url);
  if (!next) {
    window.location.assign(url);
    return;
  }
  // This entry first, so that Back brings the element back as it was.
  if (!window.history.state?.[STATE_KEY]) {
    window.history.replaceState({ ...window.history.state, [STATE_KEY]: id }, '', window.location.href);
  }
  window.history.pushState({ [STATE_KEY]: id }, '', url);
  if (inside) {
    // The same period (its address changed with the page's), or the same link.
    const again = [...next.querySelectorAll('[data-caelrik-ajax]')].find((item) => (period === null
      ? item.getAttribute('href') === href
      : item.getAttribute('data-caelrik-period') === period));
    // In a closed dropdown, its button.
    const menu = again?.closest('details');
    (menu && !menu.open ? menu.querySelector('summary') : again ?? next)?.focus?.();
  }
}

// Back and Forward: the element as the address now shows it (index.js listens).
export async function restore(id) {
  if (!(await updatePart(id, window.location.href))) {
    window.location.reload();
  }
}
