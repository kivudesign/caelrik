// jQuery UI is only bundled in this chunk, and runs on the page's jQuery or on Caelrik's
// (loadJQuery). Only the layout rules of its widgets are loaded, not its theme: the File
// Manager has a Bootstrap look of its own (filemanager.scss), in light and dark mode.
import 'jquery-ui/themes/base/base.css';
import { buildElfinderConfig, elfinderAssets, loadAsset } from './filemanager-config.js';
import { loadJQuery } from './jquery-load.js';

export async function initFileManager(element, options) {
  const assets = elfinderAssets(options);
  // jQuery first: jQuery UI attaches itself to window.jQuery when it runs.
  const $ = await loadJQuery();
  await import('jquery-ui/dist/jquery-ui.js');
  // In this order: jQuery UI's layout (with this chunk), elFinder's stylesheet, which overrides
  // some of it, then the Bootstrap look, which overrides elFinder's.
  // loadAsset() adds elFinder's <link> at once, before the import adds the look's: they load
  // together, in that order.
  await Promise.all([
    ...assets.styles.map((url) => loadAsset('link', url)),
    import('../scss/filemanager.scss'),
  ]);
  if (!$.fn.elfinder) {
    await loadAsset('script', assets.script);
  }

  element.replaceChildren();
  return $(element).elfinder(buildElfinderConfig(options)).elfinder('instance');
}
