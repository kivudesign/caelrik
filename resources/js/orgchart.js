// Org chart (PHP: Components\OrgChart). The chart is nested lists drawn by CSS; this adds:
// - each manager's button (collapsible()) shows or hides their team: aria-expanded on the
//   button, hidden on the team's list; it fires caelrik:toggle with { id, expanded }.
// - options.expandLevels: the levels open at first (deeper teams start hidden).
// - search(): the field finds people by name or job title (accents and case aside), opens
//   their teams and says how many; Enter goes to the next one (Shift+Enter the previous one),
//   Arrow Down moves focus to it.
// - controls(): Show every team, Hide every team, and on each manager Show only their team,
//   with a path back up (a nav of buttons).
// - hovering or focusing a person highlights them, their managers up to the top and their team.
// - options.selectable: choosing a person fires caelrik:select with { id, name, title }.
// - options.teamUrl: a team not in the page is loaded the first time it is opened; the
//   endpoint answers the team as an org chart with the same id.
// - Editing (createUrl(), updateUrl(), deleteUrl()): the forms are sent in the page (a Remove
//   after a confirmation), the server answers with the chart rendered again (or redirects to its
//   page), and the result is said. The teams open, shown alone, searched or chosen stay so.
//   The manager lists are made again when a form opens, from the people in the page.
// Without JavaScript the team buttons and the search are hidden, everyone loaded is shown, and
// the forms open as popovers and are sent as pages.
import { confirmAction } from './action.js';

const normalize = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
const fill = (template, values) => String(template ?? '').replace(/\{(\w+)\}/g, (match, key) => (
  key in values ? String(values[key]) : match
));

// Popovers open and close natively; where the browser lacks them, the form stays where it is.
const hide = (popover) => {
  try {
    popover?.hidePopover?.();
  } catch {
    // Already closed.
  }
};

export function initOrgChart(element, options = {}, deps = {}) {
  const send = deps.fetch ?? ((...args) => window.fetch(...args));
  const ask = deps.confirm ?? confirmAction;
  const labels = options.labels ?? {};
  const doc = element.ownerDocument;
  const status = element.querySelector('[data-caelrik-orgchart-status]');
  const field = element.querySelector('[data-caelrik-orgchart-find]');
  const path = element.querySelector('.caelrik-orgchart-path');
  let matches = [];
  let cursor = -1;
  let focused = null;

  const say = (text) => {
    if (!status) {
      return;
    }
    status.textContent = '';
    setTimeout(() => {
      status.textContent = text;
    }, 50);
  };

  const items = () => [...element.querySelectorAll('.caelrik-orgchart-item')];
  const itemOf = (id) => items().find((item) => item.dataset.person === String(id)) ?? null;
  const nodeOf = (item) => item.querySelector(':scope > .caelrik-orgchart-node');
  const nameOf = (item) => nodeOf(item).querySelector('.caelrik-orgchart-name').textContent.trim();
  const titleOf = (item) => nodeOf(item).querySelector('.caelrik-orgchart-title')?.textContent.trim() ?? null;
  const toggleOf = (item) => nodeOf(item).querySelector(':scope > .caelrik-orgchart-toggle');
  const focusButtonOf = (item) => nodeOf(item).querySelector(':scope > .caelrik-orgchart-focus');
  const teamOf = (button) => doc.getElementById(button.getAttribute('aria-controls'));
  // Their managers, the nearest first.
  const managers = (item) => {
    const list = [];
    let manager = item.parentElement?.closest('.caelrik-orgchart-item');
    while (manager && element.contains(manager)) {
      list.push(manager);
      manager = manager.parentElement?.closest('.caelrik-orgchart-item');
    }
    return list;
  };

  // A team that is not in the page yet: the chart the endpoint answers, its people at the
  // level under their manager.
  const load = async (button) => {
    const team = teamOf(button);
    const item = button.closest('.caelrik-orgchart-item');
    if (!team || !item || team.getAttribute('aria-busy') === 'true') {
      return;
    }
    const name = nameOf(item);
    team.setAttribute('aria-busy', 'true');
    say(fill(labels.loading, { name }));
    let people = null;
    let answerForms = [];
    try {
      const response = await send(options.teamUrl.replace('{id}', encodeURIComponent(item.dataset.person)), {
        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (response.ok) {
        const answer = new DOMParser().parseFromString(await response.text(), 'text/html');
        const chart = answer.getElementById(element.id) ?? answer.querySelector('.caelrik-orgchart');
        people = chart?.querySelector('.caelrik-orgchart-tree')?.children ?? null;
        answerForms = [...(chart?.querySelectorAll('.caelrik-orgchart-forms > [popover]') ?? [])]
          .filter((popover) => !popover.id.endsWith('-add'));
      }
    } catch {
      people = null;
    }
    team.removeAttribute('aria-busy');
    if (!people || people.length === 0) {
      set(button, false);
      say(fill(labels.loadFailed, { name }));
      return;
    }
    const level = Number(item.dataset.level ?? 1);
    const imported = [...people].map((person) => doc.importNode(person, true));
    for (const person of imported) {
      for (const member of [person, ...person.querySelectorAll('.caelrik-orgchart-item')]) {
        member.dataset.level = String(Number(member.dataset.level ?? 1) + level);
      }
    }
    team.replaceChildren(...imported);
    delete team.dataset.caelrikOrgchartLater;
    // The Change forms of the people loaded, if the chart is editable.
    const forms = element.querySelector('.caelrik-orgchart-forms');
    for (const popover of answerForms) {
      if (forms && !doc.getElementById(popover.id)) {
        forms.append(doc.importNode(popover, true));
      }
    }
    nodeOf(item).querySelector(':scope > .caelrik-orgchart-more')?.remove();
    say('');
    if (field?.value.trim()) {
      find(field.value);
    }
  };

  // Opens or closes a team; a team not in the page yet is loaded when it opens (the promise
  // says when it is there).
  function set(button, expanded, { fetchTeam = true } = {}) {
    const team = teamOf(button);
    if (!team) {
      return Promise.resolve();
    }
    const later = team.dataset.caelrikOrgchartLater !== undefined;
    if (expanded && later && (!fetchTeam || !options.teamUrl)) {
      return Promise.resolve();
    }
    button.setAttribute('aria-expanded', String(expanded));
    team.hidden = !expanded;
    button.closest('.caelrik-orgchart-item')?.classList.toggle('is-collapsed', !expanded);
    return expanded && later ? load(button) : Promise.resolve();
  }

  const toggles = () => [...element.querySelectorAll('.caelrik-orgchart-toggle')];
  const openTo = (item) => managers(item).forEach((manager) => {
    const toggle = toggleOf(manager);
    if (toggle && toggle.getAttribute('aria-expanded') !== 'true') {
      set(toggle, true);
    }
  });

  // Highlight: a person, their managers and their team; the others fade.
  const clear = () => {
    element.classList.remove('is-highlighting');
    element.querySelectorAll('.is-active, .is-chain, .is-report').forEach((item) => {
      item.classList.remove('is-active', 'is-chain', 'is-report');
    });
  };
  const highlight = (item) => {
    clear();
    if (!item) {
      return;
    }
    element.classList.add('is-highlighting');
    item.classList.add('is-active');
    managers(item).forEach((manager) => manager.classList.add('is-chain'));
    item.querySelectorAll(':scope > .caelrik-orgchart-team > .caelrik-orgchart-item')
      .forEach((report) => report.classList.add('is-report'));
  };

  const select = (item) => {
    if (!item) {
      return null;
    }
    element.querySelectorAll('.caelrik-orgchart-item.is-selected').forEach((selected) => {
      selected.classList.remove('is-selected');
      nodeOf(selected).removeAttribute('aria-current');
    });
    item.classList.add('is-selected');
    nodeOf(item).setAttribute('aria-current', 'true');
    const detail = { id: item.dataset.person, name: nameOf(item), title: titleOf(item) };
    element.dispatchEvent(new CustomEvent('caelrik:select', { bubbles: true, detail }));
    return detail;
  };

  // Search: matches by name or job title; Enter goes from one to the next.
  function find(query) {
    const words = normalize(String(query ?? '').trim());
    element.querySelectorAll('.is-match, .is-current-match').forEach((item) => {
      item.classList.remove('is-match', 'is-current-match');
    });
    matches = [];
    cursor = -1;
    if (words === '') {
      element.classList.remove('is-searching');
      say('');
      return [];
    }
    matches = items().filter((item) => normalize(`${nameOf(item)} ${titleOf(item) ?? ''}`).includes(words));
    element.classList.add('is-searching');
    if (focused && matches.some((item) => item !== focused && !focused.contains(item))) {
      focusTeam(null, { quiet: true });
    }
    for (const item of matches) {
      item.classList.add('is-match');
      openTo(item);
    }
    const count = matches.length;
    say(count === 0 ? labels.foundNone : fill(count === 1 ? labels.foundOne : labels.found, { count }));
    return matches.map((item) => item.dataset.person);
  }

  const reduceMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? true;
  const go = (step) => {
    if (matches.length === 0) {
      return null;
    }
    cursor = (cursor + step + matches.length) % matches.length;
    const item = matches[cursor];
    element.querySelector('.is-current-match')?.classList.remove('is-current-match');
    item.classList.add('is-current-match');
    nodeOf(item).scrollIntoView?.({ block: 'nearest', inline: 'center', behavior: reduceMotion() ? 'auto' : 'smooth' });
    say(fill(labels.match, { index: cursor + 1, count: matches.length, name: nameOf(item) }));
    return item.dataset.person;
  };

  // Show only a team: the manager, their team, and a path back up to everyone.
  const renderPath = () => {
    if (!path) {
      return;
    }
    if (!focused) {
      path.hidden = true;
      path.replaceChildren();
      return;
    }
    const step = (text, id) => {
      const button = doc.createElement('button');
      button.type = 'button';
      button.className = 'btn btn-link btn-sm';
      button.dataset.caelrikOrgchartPath = id;
      button.textContent = text;
      return button;
    };
    const current = doc.createElement('span');
    current.setAttribute('aria-current', 'true');
    current.textContent = nameOf(focused);
    const steps = [
      step(labels.everyone ?? 'Everyone', ''),
      ...managers(focused).reverse().map((manager) => step(nameOf(manager), manager.dataset.person)),
      current,
    ];
    // Between the steps, a separator screen readers skip.
    path.replaceChildren(...steps.flatMap((part, index) => {
      if (index === 0) {
        return [part];
      }
      const separator = doc.createElement('span');
      separator.className = 'caelrik-orgchart-path-separator';
      separator.setAttribute('aria-hidden', 'true');
      separator.textContent = '/';
      return [separator, part];
    }));
    path.hidden = false;
  };

  function focusTeam(item, { quiet = false } = {}) {
    element.querySelectorAll('.is-focus, .is-focus-up').forEach((other) => {
      other.classList.remove('is-focus', 'is-focus-up');
    });
    element.querySelectorAll('.caelrik-orgchart-focus[aria-pressed="true"]')
      .forEach((button) => button.setAttribute('aria-pressed', 'false'));
    focused = item && element.contains(item) ? item : null;
    element.classList.toggle('is-focused', focused !== null);
    if (focused) {
      focused.classList.add('is-focus');
      managers(focused).forEach((manager) => manager.classList.add('is-focus-up'));
      openTo(focused);
      const toggle = toggleOf(focused);
      if (toggle && toggle.getAttribute('aria-expanded') !== 'true') {
        set(toggle, true);
      }
      focusButtonOf(focused)?.setAttribute('aria-pressed', 'true');
    }
    renderPath();
    if (!quiet) {
      say(focused ? fill(labels.focused, { name: nameOf(focused) }) : (labels.everyone ?? ''));
    }
    return focused?.dataset.person ?? null;
  }

  element.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target || !element.contains(target)) {
      return;
    }
    const toggle = target.closest('.caelrik-orgchart-toggle');
    if (toggle) {
      const expanded = toggle.getAttribute('aria-expanded') !== 'true';
      set(toggle, expanded);
      element.dispatchEvent(new CustomEvent('caelrik:toggle', {
        bubbles: true,
        detail: { id: toggle.getAttribute('aria-controls'), expanded },
      }));
      return;
    }
    if (target.closest('[data-caelrik-orgchart-expand-all]')) {
      toggles().forEach((button) => set(button, true, { fetchTeam: false }));
      return;
    }
    if (target.closest('[data-caelrik-orgchart-collapse-all]')) {
      focusTeam(null, { quiet: true });
      toggles().forEach((button) => set(button, false));
      return;
    }
    const focusButton = target.closest('.caelrik-orgchart-focus');
    if (focusButton) {
      const item = focusButton.closest('.caelrik-orgchart-item');
      focusTeam(focusButton.getAttribute('aria-pressed') === 'true' ? null : item);
      focusButton.focus();
      return;
    }
    const step = target.closest('[data-caelrik-orgchart-path]');
    if (step) {
      const before = focused;
      const item = step.dataset.caelrikOrgchartPath === '' ? null : itemOf(step.dataset.caelrikOrgchartPath);
      focusTeam(item);
      // The path is drawn again: focus goes to the team's own button.
      (focusButtonOf(item ?? before) ?? field ?? element.querySelector('.caelrik-orgchart-scroll'))?.focus();
      return;
    }
    if (options.selectable) {
      const node = target.closest('.caelrik-orgchart-node');
      const onControl = target.closest('a, button:not(.caelrik-orgchart-select), input');
      if (node && !onControl) {
        select(node.closest('.caelrik-orgchart-item'));
      }
    }
  });

  // Highlight follows the pointer and the focus.
  const nodeIn = (target) => (target instanceof Element ? target.closest('.caelrik-orgchart-node') : null);
  const enter = (event) => {
    const node = nodeIn(event.target);
    if (node && element.contains(node)) {
      highlight(node.closest('.caelrik-orgchart-item'));
    }
  };
  const leave = (event) => {
    const node = nodeIn(event.target);
    if (node && !node.contains(event.relatedTarget)) {
      clear();
    }
  };
  element.addEventListener('pointerover', enter);
  element.addEventListener('pointerout', leave);
  element.addEventListener('focusin', enter);
  element.addEventListener('focusout', leave);

  if (field) {
    let timer = null;
    field.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => find(field.value), 150);
    });
    field.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
        clearTimeout(timer);
        if (normalize(field.value.trim()) !== '' && matches.length === 0 && cursor === -1) {
          find(field.value);
        }
        go(event.shiftKey ? -1 : 1);
      } else if (event.key === 'ArrowDown' && cursor >= 0) {
        event.preventDefault();
        const node = nodeOf(matches[cursor]);
        const control = node.querySelector('a, .caelrik-orgchart-select');
        if (control) {
          control.focus();
        } else {
          node.tabIndex = -1;
          node.focus();
        }
      } else if (event.key === 'Escape' && field.value !== '') {
        field.value = '';
        find('');
      }
    });
  }

  // Editing.
  const formFor = (id) => [...element.querySelectorAll('.caelrik-orgchart-change-form')]
    .find((form) => form.dataset.person === String(id)) ?? null;

  // A form's managers: everyone in the page but the person and the people under them.
  const listManagers = (form) => {
    const select = form?.querySelector('[data-caelrik-orgchart-managers]');
    if (!select) {
      return;
    }
    const self = form.dataset.person === undefined ? null : itemOf(form.dataset.person);
    const chosen = select.value;
    const known = new Map([...select.options].map((option) => [option.value, option.textContent]));
    const people = items().filter((item) => !self || (item !== self && !self.contains(item)));
    const options = [['', labels.nobody ?? known.get('') ?? '']];
    for (const item of people) {
      options.push([item.dataset.person, nameOf(item)]);
    }
    // A manager not in the page (a team loaded from its own page) stays a choice.
    if (chosen !== '' && !options.some(([value]) => value === chosen)) {
      options.splice(1, 0, [chosen, known.get(chosen) ?? chosen]);
    }
    select.replaceChildren(...options.map(([value, text]) => {
      const option = doc.createElement('option');
      option.value = value;
      option.textContent = text;
      option.selected = value === chosen;
      return option;
    }));
  };

  // What the person sees, kept when the chart is drawn again.
  const remember = () => ({
    closed: toggles().filter((button) => button.getAttribute('aria-expanded') === 'false')
      .map((button) => button.closest('.caelrik-orgchart-item')?.dataset.person),
    opened: toggles().filter((button) => button.getAttribute('aria-expanded') === 'true')
      .map((button) => button.closest('.caelrik-orgchart-item')?.dataset.person),
    focused: focused?.dataset.person ?? null,
    selected: element.querySelector('.caelrik-orgchart-item.is-selected')?.dataset.person ?? null,
  });
  const restore = async (view) => {
    const loading = [];
    for (const button of toggles()) {
      const person = button.closest('.caelrik-orgchart-item')?.dataset.person;
      if (view.closed.includes(person)) {
        set(button, false);
      } else if (view.opened.includes(person)) {
        loading.push(set(button, true));
      }
    }
    await Promise.all(loading);
    const chosen = view.selected === null ? null : itemOf(view.selected);
    if (chosen) {
      chosen.classList.add('is-selected');
      nodeOf(chosen).setAttribute('aria-current', 'true');
    }
    focused = null;
    focusTeam(view.focused === null ? null : itemOf(view.focused), { quiet: true });
    if (field?.value.trim()) {
      find(field.value);
    }
  };

  // A person's manager and their managers open, loading the teams not in the page, so that the
  // person (added or moved there) is shown.
  const reveal = async (managerId) => {
    const chain = [];
    for (let manager = managerId ? itemOf(managerId) : null; manager; manager = managers(manager)[0] ?? null) {
      chain.unshift(manager);
    }
    for (const manager of chain) {
      const toggle = toggleOf(manager);
      if (toggle && toggle.getAttribute('aria-expanded') !== 'true') {
        await set(toggle, true);
      }
    }
  };

  // The chart rendered again by PHP (alone, or in its page): its people and its forms.
  const replace = async (html) => {
    const answer = new DOMParser().parseFromString(html, 'text/html');
    const chart = answer.getElementById(element.id);
    if (!chart) {
      return false;
    }
    const view = remember();
    clear();
    element.querySelectorAll('[popover]').forEach(hide);
    for (const selector of ['.caelrik-orgchart-scroll', '.caelrik-orgchart-forms']) {
      const fresh = chart.querySelector(selector);
      const old = element.querySelector(selector);
      if (fresh && old) {
        old.replaceWith(doc.importNode(fresh, true));
      }
    }
    await restore(view);
    return true;
  };

  // A form sent in the page; a refused one keeps its form open and says why.
  const post = async (form) => {
    const headers = { Accept: 'text/html, application/json', 'X-Requested-With': 'XMLHttpRequest' };
    if (options.csrf) {
      headers[options.csrf.header] = options.csrf.token;
    }
    try {
      const response = await send(form.action, {
        method: 'POST', headers, body: new FormData(form), credentials: 'same-origin',
      });
      const type = response.headers?.get('Content-Type') ?? '';
      if (!response.ok) {
        const answer = type.includes('json') ? await response.json().catch(() => null) : null;
        return { ok: false, message: typeof answer?.message === 'string' ? answer.message : null };
      }
      return { ok: true, html: type.includes('html') ? await response.text() : '' };
    } catch {
      return { ok: false, message: null };
    }
  };

  const submit = async (form) => {
    const popover = form.closest('[popover]');
    const remove = form.matches('.caelrik-orgchart-remove');
    const added = form.matches('[data-caelrik-orgchart-add]');
    const person = form.dataset.person ?? null;
    const manager = remove ? null : (form.elements.parent?.value || null);
    const before = person === null ? null : itemOf(person);
    const name = remove || !form.elements.name?.value.trim()
      ? (before ? nameOf(before) : '')
      : form.elements.name.value.trim();
    // After a removal, focus goes to their manager.
    const above = before ? managers(before)[0]?.dataset.person ?? null : null;
    if (remove) {
      hide(popover);
      const confirmed = await ask({
        question: fill(labels.confirmRemove ?? 'Remove {name}?', { name }),
        confirmLabel: labels.remove ?? 'Remove',
        cancelLabel: labels.cancel ?? 'Cancel',
        danger: true,
      });
      if (!confirmed) {
        (before ? nodeOf(before).querySelector('.caelrik-orgchart-change') : null)?.focus();
        return;
      }
    }
    element.setAttribute('aria-busy', 'true');
    const answer = await post(form);
    element.removeAttribute('aria-busy');
    if (!answer.ok) {
      const failed = labels.failed ?? 'The org chart could not be changed.';
      say(answer.message ? `${answer.message} ${failed}` : failed);
      return;
    }
    hide(popover);
    if (!(await replace(answer.html))) {
      window.location.reload();
      return;
    }
    await reveal(manager);
    if (added) {
      form.reset?.();
    }
    say(fill(added ? labels.added : (remove ? labels.removed : labels.changed), { name }));
    const back = remove ? above : person;
    const again = back === null || added ? null : itemOf(back);
    const target = (again ? nodeOf(again).querySelector('.caelrik-orgchart-change') : null)
      ?? element.querySelector('.caelrik-orgchart-add')
      ?? element.querySelector('.caelrik-orgchart-scroll');
    target?.focus();
    element.dispatchEvent(new CustomEvent('caelrik:orgchartchange', {
      bubbles: true,
      detail: { action: added ? 'add' : (remove ? 'remove' : 'change'), id: added ? null : person, name },
    }));
  };

  if (options.editable) {
    element.addEventListener('submit', (event) => {
      const form = event.target.closest('.caelrik-orgchart-change-form, .caelrik-orgchart-remove, [data-caelrik-orgchart-add]');
      if (form) {
        event.preventDefault();
        submit(form);
      }
    });
    // The managers are listed again as a form opens: people may have been added, moved or loaded.
    element.addEventListener('click', (event) => {
      const opener = event.target instanceof Element ? event.target.closest('[popovertarget]') : null;
      const popover = opener ? doc.getElementById(opener.getAttribute('popovertarget')) : null;
      if (popover && element.contains(popover)) {
        listManagers(popover.querySelector('form'));
      }
    }, true);
  }

  const levels = Number(options.expandLevels) || 0;
  if (levels > 0) {
    for (const button of toggles()) {
      const level = Number(button.closest('.caelrik-orgchart-item')?.dataset.level ?? 1);
      set(button, level < levels, { fetchTeam: false });
    }
  }

  return {
    expandAll: () => toggles().forEach((button) => set(button, true, { fetchTeam: false })),
    collapseAll: () => toggles().forEach((button) => set(button, false)),
    find,
    next: () => go(1),
    previous: () => go(-1),
    select: (id) => select(itemOf(id)),
    focusTeam: (id) => focusTeam(id === null || id === undefined ? null : itemOf(id)),
    highlight: (id) => highlight(itemOf(id)),
    clear,
    submit,
    listManagers: (id) => listManagers(id === null || id === undefined
      ? element.querySelector('[data-caelrik-orgchart-add]')
      : formFor(id)),
  };
}
