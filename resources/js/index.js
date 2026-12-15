import 'datatables.net-bs5/css/dataTables.bootstrap5.css';
import 'datatables.net-buttons-bs5/css/buttons.bootstrap5.css';
import '../scss/caelrik.scss';

import { registerChartTheme } from './chart-theme.js';
import { autoInit, init, register } from './core.js';
import { refresh, refreshAfterAction } from './refresh.js';

// Each library is loaded on demand, only on pages that contain that component.
register('grid', async (element, options) => (await import('./grid.js')).initGrid(element, options));
register('listview', async (element, options) => (await import('./listview.js')).initListView(element, options));
register('treeview', async (element, options) => (await import('./tree.js')).initTree(element, options));
register('treelist', async (element, options) => (await import('./treelist.js')).initTreeList(element, options));
register('taskboard', async (element, options) => (await import('./taskboard.js')).initTaskBoard(element, options));
register('usermenu', async (element, options) => (await import('./usermenu.js')).initUserMenu(element, options));
// The layout, the breadcrumb, cards, record views, stats, QR codes and barcodes are HTML and CSS (Bootstrap's offcanvas opens the sidebar on
// small screens): nothing to set up.
register('adminlayout', () => true);
register('breadcrumb', () => true);
register('card', () => true);
register('recordview', () => true);
register('stat', () => true);
register('stats', () => true);
register('qrcode', () => true);
register('barcode', () => true);
register('orgchart', async (element, options) => (await import('./orgchart.js')).initOrgChart(element, options));
register('map', async (element, options) => (await import('./map.js')).initMap(element, options));
register('pdfviewer', async (element, options) => (await import('./pdfviewer.js')).initPdfViewer(element, options));
register('mediaplayer', async (element, options) => (await import('./mediaplayer.js')).initMediaPlayer(element, options));
register('gantt', async (element, options) => (await import('./gantt.js')).initGantt(element, options));
register('timeline', async (element, options) => (await import('./timeline.js')).initTimeline(element, options));
register('carousel', async (element, options) => (await import('./carousel.js')).initCarousel(element, options));
register('chip', async (element, options) => (await import('./display.js')).initChip(element, options));
register('tooltip', async (element, options) => (await import('./display.js')).initTooltip(element, options));
// A popover is a disclosure, as the user menu is: Escape, focus and clicks elsewhere close it.
register('popover', async (element) => (await import('./usermenu.js')).initUserMenu(element));
register('accordion', async (element, options) => (await import('./layout.js')).initAccordion(element, options));
register('splitter', async (element, options) => (await import('./layout.js')).initSplitter(element, options));
register('tilelayout', async (element, options) => (await import('./tilelayout.js')).initTileLayout(element, options));
register('navigation', async (element, options) => (await import('./menu.js')).initNavigation(element, options));
register('menubutton', async (element) => (await import('./menu.js')).initMenuButton(element));
register('splitbutton', async (element) => (await import('./menu.js')).initMenuButton(element));
register('toolbar', async (element) => (await import('./menu.js')).initToolbar(element));
register('contextmenu', async (element, options) => (await import('./menu.js')).initContextMenu(element, options));
register('chart', async (element, options) => (await import('./chart.js')).initChart(element, options));
register('diagram', async (element, options) => (await import('./diagram.js')).initDiagram(element, options));
register('progress', async (element, options) => (await import('./progress.js')).initProgress(element, options));
register('gauge', async (element, options) => (await import('./gauge.js')).initGauge(element, options));
register('sparkline', async (element, options) => (await import('./sparkline.js')).initSparkline(element, options));
register('form', async (element, options) => (await import('./form.js')).initForm(element, options));
register('scheduler', async (element, options) => (await import('./scheduler.js')).initScheduler(element, options));
register('modal', async (element, options) => (await import('./modal.js')).initModal(element, options));
register('tabs', async (element, options) => (await import('./tabs.js')).initTabs(element, options));
register('notification', async (element, options) => (await import('./notification.js')).initNotification(element, options));
register('filemanager', async (element, options) => (await import('./filemanager.js')).initFileManager(element, options));
register('themebuilder', async (element, options) => (await import('./themebuilder.js')).initThemeBuilder(element, options));

// Shows a toast from JavaScript, e.g. after an AJAX request: Caelrik.notify('success', 'Saved.').
// The message is always treated as text.
async function notify(type, message) {
  return (await import('./notification.js')).notify(type, message);
}

// What needs JavaScript is shown once it runs (e.g. actions that open a form).
document.documentElement.classList.add('caelrik-js');

// Request actions (Action::request()) anywhere on the page, including rows a grid draws
// later: one listener asks for confirmation and sends the request, or opens the action's
// form (Action::form()).
document.addEventListener('submit', (event) => {
  const form = event.target;
  if (form instanceof HTMLFormElement && form.matches('form.caelrik-action')) {
    event.preventDefault();
    const { submitter } = event;
    if (form.dataset.caelrikFormModal) {
      import('./action-form.js').then(({ openActionForm }) => openActionForm(form));
      return;
    }
    import('./action.js').then(({ submitAction }) => submitAction(form, { submitter }));
  }
});

// An action's script loads when the pointer or keyboard focus reaches the action, so a
// click or Enter finds it ready instead of waiting for it (the first form opens at once).
const warmed = new Set();
function warmAction(event) {
  const form = event.target instanceof Element ? event.target.closest('form.caelrik-action') : null;
  const script = form && (form.dataset.caelrikFormModal ? 'form' : 'request');
  if (!script || warmed.has(script)) {
    return;
  }
  warmed.add(script);
  // Only to have it ready: the submit handler imports it again, from the cache.
  (script === 'form' ? import('./action-form.js') : import('./action.js')).catch(() => warmed.delete(script));
}
document.addEventListener('pointerover', warmAction, { passive: true });
document.addEventListener('focusin', warmAction);

// Links that update one element of the page (Action::ajax(), Chart::ajax()): the element with
// the link's data-caelrik-ajax id is fetched and put in place; Back and Forward follow. A click
// with a modifier key, or to another site, stays an ordinary link.
document.addEventListener('click', (event) => {
  const link = event.target instanceof Element ? event.target.closest('a[data-caelrik-ajax]') : null;
  if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey
    || event.shiftKey || event.altKey || (link.target && link.target !== '_self')
    || new URL(link.href, window.location.href).origin !== window.location.origin) {
    return;
  }
  event.preventDefault();
  import('./partial.js').then(({ followLink }) => followLink(link));
});
// Action::refreshes(): once a request succeeded, the components it names load their data again.
document.addEventListener('caelrik:action', refreshAfterAction);

window.addEventListener('popstate', (event) => {
  if (event.state?.caelrikAjax) {
    import('./partial.js').then(({ restore }) => restore(event.state.caelrikAjax));
  }
});

// Gives a chart new data, e.g. from a WebSocket: Caelrik.updateChart('sales', {labels: [...],
// datasets: [{label: 'Sales', data: [...]}]}); its data table follows. A gauge takes a value
// (Caelrik.updateChart('cpu', 81)), a sparkline its values (Caelrik.updateChart('visits', [3, 5, 4])).
function updateChart(target, data) {
  const element = typeof target === 'string' ? document.getElementById(target) : target;
  element?.dispatchEvent(new CustomEvent('caelrik:data', { detail: data }));
}

// Moves a progress, e.g. from a WebSocket: Caelrik.updateProgress('export', {value: 40, status:
// 'Page 40 of 120'}), or {state: 'done'}. Caelrik.trackProgress('export', '/jobs/42') follows an
// operation the page started: its URL is asked until the operation is done ({stream: true}:
// Server-Sent Events).
function updateProgress(target, data) {
  updateChart(target, data);
}

async function trackProgress(target, url, options) {
  return (await import('./progress.js')).trackProgress(target, url, options);
}

// Adds or updates a timeline's events, e.g. from a WebSocket: Caelrik.updateTimeline('order',
// {events: [{key: 'shipped', title: 'Shipped', time: 'Just now', current: true}]}).
function updateTimeline(target, data) {
  updateChart(target, data);
}

// Caelrik.trackTimeline('order', '/orders/1042/events'): the timeline follows that URL
// ({stream: true}: Server-Sent Events), e.g. once an action has started what it shows.
async function trackTimeline(target, url, options) {
  return (await import('./timeline.js')).trackTimeline(target, url, options);
}

// Gives a diagram its state: Caelrik.updateDiagram('signup', {current: 'valid', done: ['form']}).
function updateDiagram(target, state) {
  updateChart(target, state);
}

// Registers an ECharts theme for Chart::theme('name'), before or after charts load:
// Caelrik.registerChartTheme('brand', {color: ['#0b5', '#e60']}).
// Caelrik.refresh('members', 'sales'): those components load their data again (refresh.js).
const Caelrik = {
  register, init, notify, registerChartTheme, updateChart, updateDiagram, updateProgress, trackProgress, updateTimeline,
  trackTimeline, refresh,
};
window.Caelrik = Caelrik;

autoInit();

export default Caelrik;
