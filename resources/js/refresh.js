// Components that load their data again on request: a grid or a list with url() reloads its
// page of rows, a chart or a gauge with url() its data, a calendar its events. Action::refreshes()
// asks it once its request succeeded; Caelrik.refresh('members') asks it from the page's script.
// Each component listens to `caelrik:refresh` on its own element.

export const REFRESH_EVENT = 'caelrik:refresh';

// They reload after the actions of their own rows already.
const SELF_RELOADING = ['grid', 'listview', 'treelist'];

// Asks the elements with these ids to load their data again. An id that is not on the page is
// said in the console: a typing mistake in refreshes() would otherwise go unnoticed.
export function refresh(...targets) {
  for (const target of targets) {
    const element = typeof target === 'string' ? document.getElementById(target) : target;
    if (!element) {
      console.warn(`Caelrik: there is no element #${target} to refresh.`);
      continue;
    }
    element.dispatchEvent(new CustomEvent(REFRESH_EVENT));
  }
}

// After a request action succeeded: the components its data-caelrik-refresh names (ids,
// separated by spaces), or a bulk action's button (detail.refresh).
export function refreshAfterAction(event) {
  if (!event.detail?.ok || !(event.target instanceof Element)) {
    return;
  }
  const ids = event.detail.refresh
    ?? event.target.closest('[data-caelrik-refresh]')?.getAttribute('data-caelrik-refresh') ?? '';
  const names = ids.split(/\s+/).filter(Boolean).filter((id) => {
    const element = document.getElementById(id);
    return !(element?.contains(event.target) && SELF_RELOADING.includes(element.getAttribute('data-caelrik')));
  });
  if (names.length > 0) {
    refresh(...names);
  }
}
