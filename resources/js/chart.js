// Charts (Components\Chart) on Apache ECharts, tree-shaken from echarts/core: the chart types
// of Chart::type() and the components they use, in the chart chunk that pages without a chart
// never load. Charts whose Chart::options() use more (a heatmap, dataZoom, a toolbox...) also
// load chart-extras.js.
import {
  BarChart, LineChart, PieChart, RadarChart, ScatterChart,
} from 'echarts/charts';
import {
  AriaComponent, GridComponent, LegendComponent, RadarComponent, TitleComponent, TooltipComponent,
} from 'echarts/components';
import { init, registerTheme, use } from 'echarts/core';
import { LabelLayout } from 'echarts/features';
import { CanvasRenderer, SVGRenderer } from 'echarts/renderers';
import themes from 'virtual:caelrik-chart-themes';
import {
  buildChartOption, chartShape, markPeriod, needsExtras, periodUrl, readChartTheme, renderDataTable, withOwnOptions,
} from './chart-config.js';
import { colorMode, pickTheme, resolveTheme } from './chart-theme.js';
import {
  clearLoadFailure, readEndpoint, reportEndpointError, showLoadFailure, unreachable,
} from './endpoint.js';
import { prefersReducedMotion } from './core.js';
import { linkUrl } from './partial.js';

use([
  LineChart, BarChart, PieChart, RadarChart, ScatterChart,
  TitleComponent, TooltipComponent, LegendComponent, GridComponent, RadarComponent, AriaComponent,
  LabelLayout, SVGRenderer, CanvasRenderer,
]);

export async function initChart(element, options) {
  const container = element.querySelector('.caelrik-chart__canvas');
  const surface = element.querySelector('.caelrik-chart__surface');
  if (options.height) {
    container.style.height = `${options.height}px`;
  } else {
    container.classList.add(`caelrik-chart__canvas--${chartShape(options.type ?? 'line')}`);
  }

  if (needsExtras(options)) {
    await import('./chart-extras.js');
  }

  // An ECharts theme of its own (Chart::theme()), for the page's color mode; without one,
  // flat colors that follow Bootstrap and the color mode.
  const themeName = await resolveTheme(pickTheme(options.theme, colorMode(element)), {
    register: registerTheme,
    loaders: themes,
  });
  const pageTheme = themeName === null ? readChartTheme(element) : null;
  const reducedMotion = prefersReducedMotion();

  const chart = init(surface, themeName ?? undefined, { renderer: options.renderer ?? 'svg' });
  chart.setOption(buildChartOption(options, { reducedMotion, theme: pageTheme }));

  // The chart follows its container: a tile made wider, a sidebar closed.
  if (typeof ResizeObserver === 'function') {
    new ResizeObserver(() => chart.resize()).observe(container);
  }

  // New data: the chart moves to it, and its data table says it.
  let current = options.data;
  const show = async (data) => {
    const next = withOwnOptions(data, current);
    const loaded = { ...options, data: next };
    if (needsExtras(loaded)) {
      await import('./chart-extras.js');
    }
    chart.setOption(buildChartOption(loaded, { reducedMotion, theme: pageTheme }), { replaceMerge: ['series'] });
    renderDataTable(element, surface.getAttribute('aria-label') ?? '', next, options.type);
    current = next;
  };

  // Caelrik.updateChart(id, data) sends it as an event: live figures from the page's own script.
  element.addEventListener('caelrik:data', (event) => {
    if (event.detail?.datasets) {
      show(event.detail);
    }
  });

  // A dropdown of periods: Escape closes it, as a click or the focus elsewhere does.
  const periodMenu = element.querySelector('.caelrik-chart__period-menu');
  if (periodMenu) {
    (await import('./usermenu.js')).initUserMenu(periodMenu);
  }

  if (options.url) {
    // With periods(): the period chosen goes with each request, refresh() included.
    let period = options.period?.current ?? null;
    const load = () => {
      const url = periodUrl(options.url, options.period?.name, period);
      return fetch(url, { headers: { Accept: 'application/json' } })
        .catch(() => {
          throw unreachable('chart', element.id, url);
        })
        .then((response) => readEndpoint(response, 'chart', element.id, url))
        .then((payload) => show(payload.data))
        .then(() => clearLoadFailure(element))
        .catch((error) => {
          reportEndpointError(error);
          // Above the drawing, which keeps what it showed: the message and Try again.
          showLoadFailure(element, container, options.texts, () => load().catch(() => {}));
          throw error;
        });
    };
    load().catch(() => {});
    // Caelrik.refresh() and Action::refreshes(): the data again, for the period shown.
    element.addEventListener('caelrik:refresh', () => {
      load().catch(() => {});
    });
    // refresh(): again every few seconds, not while the page is hidden.
    if (options.refresh) {
      setInterval(() => {
        if (!document.hidden && element.isConnected) {
          load().catch(() => {});
        }
      }, options.refresh * 1000);
    }

    if (options.period) {
      const choose = async (key, { push }) => {
        const link = element.querySelector(`[data-caelrik-period="${CSS.escape(key)}"]`);
        if (!link || key === period) {
          return;
        }
        period = key;
        markPeriod(element, key);
        // A dropdown closes, its button keeping the focus.
        const menu = link.closest('details');
        if (menu?.open) {
          menu.open = false;
          menu.querySelector('summary')?.focus();
        }
        if (push) {
          window.history.pushState(window.history.state, '', linkUrl(link));
        }
        element.setAttribute('aria-busy', 'true');
        try {
          await load();
          const status = element.querySelector('[data-caelrik-chart-status]');
          const text = `${surface.getAttribute('aria-label') ?? ''}: ${link.textContent.trim()}`;
          if (status) {
            status.textContent = '';
            setTimeout(() => { status.textContent = text; }, 50);
          }
          element.dispatchEvent(new CustomEvent('caelrik:periodchange', { bubbles: true, detail: { period: key } }));
        } catch {
          // The page with that period, as without JavaScript.
          window.location.assign(link.href);
        } finally {
          element.removeAttribute('aria-busy');
        }
      };
      element.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('[data-caelrik-period]') : null;
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
          return;
        }
        event.preventDefault();
        choose(link.getAttribute('data-caelrik-period'), { push: true });
      });
      // Back and Forward: the period the address names, or the default.
      window.addEventListener('popstate', () => {
        if (element.isConnected) {
          const asked = new URL(window.location.href).searchParams.get(options.period.name);
          choose(asked ?? options.period.default, { push: false });
        }
      });
    }
  }

  return chart;
}

