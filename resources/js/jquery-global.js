// jQuery is a peer dependency of the File Manager only (elFinder needs it): the bundle uses the
// page's copy instead of shipping its own. The Vite build aliases every `import 'jquery'` (ours
// and the libraries') to this module, which only the File Manager's chunk imports.
const jQuery = window.jQuery;

if (!jQuery) {
  throw new Error('Caelrik: the File Manager needs jQuery. Load jQuery 3.7 or 4 before caelrik.js on this page.');
}

export default jQuery;
