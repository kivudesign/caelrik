import { loadJQuery } from '../../resources/js/jquery-load.js';

// The File Manager's jQuery: the page's copy when it has one, else Caelrik's.
describe('loadJQuery', () => {
  const pageJQuery = window.jQuery;

  afterEach(() => {
    window.jQuery = pageJQuery;
  });

  test('uses the page\'s jQuery when it has one', async () => {
    const page = () => {};
    window.jQuery = page;
    await expect(loadJQuery()).resolves.toBe(page);
  });

  test('loads Caelrik\'s jQuery when the page has none, as window.jQuery', async () => {
    delete window.jQuery;
    const jQuery = await loadJQuery();
    expect(typeof jQuery.fn.jquery).toBe('string');
    expect(window.jQuery).toBe(jQuery);
  });
});
