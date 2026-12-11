import {
  endpointProblem, EndpointError, readEndpoint, reportEndpointError, unreachable,
} from '../../resources/js/endpoint.js';

const answer = (status, body, type = 'application/json') => ({
  status, headers: new Map([['Content-Type', type]]), text: async () => body,
});

describe('endpoint problems', () => {
  test('each cause says what to check', () => {
    const problem = (status, json, contentType = 'application/json') => endpointProblem('grid', 'staff', '/staff/data', { status, contentType, json });

    expect(problem(0)).toMatch(/^Caelrik: grid #staff: \/staff\/data could not be reached/);
    expect(problem(404)).toBe('Caelrik: grid #staff: /staff/data answered 404: no route answers this URL: check the URL given to url(), and the route.');
    expect(problem(403)).toMatch(/refused: check that the user may see this data/);
    expect(problem(500)).toMatch(/answered 500: the endpoint failed: see the server's error log/);
    expect(problem(200, undefined, 'text/html; charset=UTF-8')).toMatch(/answered 200 with text\/html, not JSON/);
    expect(problem(200, { rows: [] })).toMatch(/without a "data" list: answer it with json_encode\(\$grid->respond/);
    expect(problem(200, { data: [], meta: {} })).toBeNull();
  });

  test('a chart needs data, a gauge any JSON', () => {
    expect(endpointProblem('chart', 'sales', '/s', { status: 200, json: { labels: [] } })).toMatch(/without "data"/);
    expect(endpointProblem('chart', 'sales', '/s', { status: 200, json: { data: { datasets: [] } } })).toBeNull();
    expect(endpointProblem('gauge', 'cpu', '/cpu', { status: 200, json: 81 })).toBeNull();
  });

  test('readEndpoint returns the JSON, or throws the problem', async () => {
    await expect(readEndpoint(answer(200, '{"data": []}'), 'listview', 'news', '/news')).resolves.toEqual({ data: [] });
    await expect(readEndpoint(answer(200, 'Notice: x {"data": []}', 'text/html'), 'listview', 'news', '/news'))
      .rejects.toThrow(EndpointError);
    expect(unreachable('gauge', 'cpu', '/cpu').message).toMatch(/could not be reached/);
  });

  test('the same failure is logged once', () => {
    const error = jest.spyOn(console, 'error').mockImplementation(() => {});
    reportEndpointError(new EndpointError('Caelrik: once'));
    reportEndpointError(new EndpointError('Caelrik: once'));
    expect(error).toHaveBeenCalledTimes(1);
    error.mockRestore();
  });
});

describe('the stylesheet check', () => {
  afterEach(() => {
    document.body.innerHTML = '';
    document.documentElement.removeAttribute('style');
  });

  test('warns when a component is on the page without caelrik.css', async () => {
    const { checkStylesheet } = await import('../../resources/js/core.js');
    const warn = jest.spyOn(console, 'warn').mockImplementation(() => {});
    document.body.innerHTML = '<div data-caelrik="grid"></div>';
    expect(checkStylesheet()).toBe(false);
    expect(warn.mock.calls[0][0]).toMatch(/caelrik\.css is not loaded.*Assets::tags/);

    document.documentElement.style.setProperty('--caelrik-required-color', '#dc3545');
    expect(checkStylesheet()).toBe(true);
    // Without a component, nothing to say.
    document.body.innerHTML = '';
    document.documentElement.removeAttribute('style');
    expect(checkStylesheet()).toBe(true);
    expect(warn).toHaveBeenCalledTimes(1);
    warn.mockRestore();
  });
});

describe('the message of a failed load', () => {
  test('shows once before its anchor, asks again from its button, and goes once the data came', async () => {
    const { clearLoadFailure, showLoadFailure } = await import('../../resources/js/endpoint.js');
    document.body.innerHTML = '<figure id="sales"><div class="header"></div><div class="canvas"></div></figure>';
    const chart = document.getElementById('sales');
    const retry = jest.fn();

    showLoadFailure(chart, chart.querySelector('.canvas'), { loadFailed: 'Pas de données.', retry: 'Réessayer' }, retry);
    showLoadFailure(chart, chart.querySelector('.canvas'), { loadFailed: 'Again' }, retry);
    const boxes = chart.querySelectorAll('[role="alert"]');
    expect(boxes).toHaveLength(1);
    expect(boxes[0].nextElementSibling.className).toBe('canvas');
    expect(boxes[0].textContent).toBe('Pas de données. Réessayer');

    const button = boxes[0].querySelector('button');
    button.focus();
    button.click();
    expect(retry).toHaveBeenCalledTimes(1);

    clearLoadFailure(chart);
    expect(chart.querySelector('[role="alert"]')).toBeNull();
    expect(document.activeElement).toBe(chart);
    document.body.innerHTML = '';
  });
});
