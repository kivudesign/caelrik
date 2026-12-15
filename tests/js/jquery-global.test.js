// The File Manager's chunk is the only one that imports jQuery: it says what to load when the
// page has none.
describe('jquery-global', () => {
  const pageJQuery = window.jQuery;

  afterEach(() => {
    window.jQuery = pageJQuery;
  });

  test('gives the page\'s jQuery', () => {
    const page = () => {};
    window.jQuery = page;
    jest.isolateModules(() => {
      expect(require('../../resources/js/jquery-global.js').default).toBe(page);
    });
  });

  test('says the File Manager needs jQuery when the page has none', () => {
    delete window.jQuery;
    jest.isolateModules(() => {
      expect(() => require('../../resources/js/jquery-global.js')).toThrow(
        'Caelrik: the File Manager needs jQuery. Load jQuery 3.7 or 4 before caelrik.js on this page.',
      );
    });
  });
});
