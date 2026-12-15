// The File Manager's jQuery (elFinder and jQuery UI run on it): the page's copy when it has
// one, else the copy bundled with Caelrik, in a chunk of its own that loads only then. elFinder
// and jQuery UI find it as window.jQuery.
export async function loadJQuery() {
  if (!window.jQuery) {
    const module = await import('jquery');
    window.jQuery = module.default ?? module.jQuery;
  }
  return window.jQuery;
}
