import { jest } from '@jest/globals';
import { linkUrl, pickElement, updatePart } from '../../resources/js/partial.js';

describe('a part of the page updated in place', () => {
  afterEach(() => {
    delete global.fetch;
  });

  test('pickElement takes the target from a whole page or from the element alone, without scripts', () => {
    const page = '<html><body><h1>Page</h1><div id="sales"><p>Week</p><script>window.ran = true;</script></div></body></html>';
    const fresh = pickElement(page, 'sales');
    expect(fresh.outerHTML).toBe('<div id="sales"><p>Week</p></div>');
    expect(pickElement('<div id="sales">Year</div>', 'sales').textContent).toBe('Year');
    expect(pickElement('<p>Nothing here</p>', 'sales')).toBeNull();
  });

  test('a period link sets its parameter in the current address, keeping the others', () => {
    window.history.replaceState(null, '', '/dashboard?period=month&shop=2#top');
    document.body.innerHTML = '<a href="?visits=year" data-caelrik-param="visits" data-caelrik-period="year">Year</a>'
      + '<a href="/orders?page=2">Next</a>';
    const [period, plain] = document.querySelectorAll('a');
    expect(linkUrl(period).href).toBe('http://localhost/dashboard?period=month&shop=2&visits=year');
    expect(linkUrl(plain).href).toBe('http://localhost/orders?page=2');
  });

  test('updatePart swaps the target, asks with its id, and says what was updated', async () => {
    jest.useFakeTimers();
    document.body.innerHTML = '<main><div id="step">Step 1</div></main>';
    global.fetch = jest.fn(async () => ({
      ok: true,
      text: async () => '<main><div id="step" data-caelrik-updated="Step 2">Step 2</div></main>',
    }));
    const updated = jest.fn();
    document.addEventListener('caelrik:updated', updated);

    const next = await updatePart('step', '/wizard?step=2');
    expect(global.fetch).toHaveBeenCalledWith('/wizard?step=2', expect.objectContaining({
      headers: { Accept: 'text/html', 'X-Caelrik-Target': 'step' },
    }));
    expect(document.getElementById('step')).toBe(next);
    expect(next.textContent).toBe('Step 2');
    expect(next.hasAttribute('aria-busy')).toBe(false);
    expect(updated).toHaveBeenCalledTimes(1);
    jest.runAllTimers();
    expect(document.getElementById('caelrik-ajax-status').textContent).toBe('Step 2');
    jest.useRealTimers();
  });

  test('a failed request or an answer without the target changes nothing', async () => {
    document.body.innerHTML = '<div id="step">Step 1</div>';
    global.fetch = jest.fn(async () => ({ ok: false, text: async () => '' }));
    expect(await updatePart('step', '/x')).toBeNull();
    global.fetch = jest.fn(async () => ({ ok: true, text: async () => '<p>Other</p>' }));
    expect(await updatePart('step', '/x')).toBeNull();
    expect(document.getElementById('step').textContent).toBe('Step 1');
    expect(document.getElementById('step').hasAttribute('aria-busy')).toBe(false);
  });
});
