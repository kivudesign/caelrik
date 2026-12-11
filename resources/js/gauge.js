// Gauges (Components\Gauge) drawn by ECharts: a dial with a needle, or a bar. The meter around
// the drawing says the value to screen readers, and follows each new value: from url() every
// refresh() seconds, or Caelrik.updateChart(id, 81) from the page's script.
import { BarChart, GaugeChart } from 'echarts/charts';
import { GridComponent, MarkAreaComponent, MarkLineComponent } from 'echarts/components';
import { init, use } from 'echarts/core';
import { SVGRenderer } from 'echarts/renderers';
import { prefersReducedMotion } from './core.js';
import {
  clearLoadFailure, readEndpoint, reportEndpointError, showLoadFailure, unreachable,
} from './endpoint.js';
import {
  bandOf, barHeight, buildGaugeOption, gaugeText, gaugeValueText, meterNumber, readGaugeColors,
} from './gauge-config.js';

use([GaugeChart, BarChart, GridComponent, MarkLineComponent, MarkAreaComponent, SVGRenderer]);

// A number from Caelrik.updateChart(): 81, "81" or {value: 81}.
function readValue(data) {
  const value = data !== null && typeof data === 'object' ? data.value : data;
  return value === null || value === undefined || value === '' ? Number.NaN : Number(value);
}

export function initGauge(element, options) {
  const host = element.querySelector('.caelrik-gauge-chart');
  const meter = element.querySelector('[role="meter"]');
  const valueText = element.querySelector('.caelrik-gauge-value');
  const bandText = element.querySelector('.caelrik-gauge-band');
  if (options.shape === 'linear') {
    host.style.height = `${barHeight(options)}px`;
  }
  const reducedMotion = prefersReducedMotion();
  const chart = init(host, null, { renderer: 'svg' });
  let value = Number(options.value ?? 0);
  const draw = () => chart.setOption(buildGaugeOption(options, value, {
    colors: readGaugeColors(element),
    reducedMotion,
  }));
  draw();
  element.classList.add('is-drawn');

  const show = (next) => {
    if (!Number.isFinite(next)) {
      return;
    }
    value = next;
    draw();
    meter.setAttribute('aria-valuenow', meterNumber(options, value));
    meter.setAttribute('aria-valuetext', gaugeValueText(options, value));
    valueText.textContent = gaugeText(options, value);
    bandText.textContent = bandOf(options, value)?.label ?? '';
  };

  element.addEventListener('caelrik:data', (event) => show(readValue(event.detail)));

  if (typeof ResizeObserver === 'function') {
    new ResizeObserver(() => chart.resize()).observe(host);
  }
  // The page's colors follow its color mode.
  const root = element.closest('[data-bs-theme]') ?? document.documentElement;
  new MutationObserver(draw).observe(root, { attributes: true, attributeFilter: ['data-bs-theme'] });

  if (options.url) {
    const load = () => fetch(options.url, { headers: { Accept: 'application/json' } })
      .catch(() => {
        throw unreachable('gauge', element.id, options.url);
      })
      .then((response) => readEndpoint(response, 'gauge', element.id, options.url))
      .then((payload) => show(readValue(payload)))
      .then(() => clearLoadFailure(element))
      .catch((error) => {
        reportEndpointError(error);
        // Under the gauge, which keeps its last value: the message and Try again.
        showLoadFailure(element, null, options.labels, load);
      });
    load();
    // Caelrik.refresh() and Action::refreshes(): the value again.
    element.addEventListener('caelrik:refresh', load);
    if (options.refresh) {
      setInterval(() => {
        if (!document.hidden && element.isConnected) {
          load();
        }
      }, options.refresh * 1000);
    }
  }

  return chart;
}
