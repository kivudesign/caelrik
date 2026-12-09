import DefaultTheme from 'vitepress/theme';
import Demo from './components/Demo.vue';
import IconList from './components/IconList.vue';
import './custom.css';

// A page opened before the site was deployed again asks for its build's files, such as the
// search box's, which the new build has renamed: the import fails, and the search box does
// not open. The page then reloads, once, on the new build. A second failure within 10
// seconds is the network's, not the build's: it is left to fail rather than reload in a loop.
const RELOADED_AT = 'caelrik-docs-reloaded-at';
// The message of a failed import of a script: Chromium, Firefox, Safari.
const STALE_IMPORT = /dynamically imported module|Importing a module script failed/i;

function isStaleImport(error) {
  return STALE_IMPORT.test(String(error?.message ?? error ?? ''));
}

function reloadOnce() {
  try {
    const last = Number(sessionStorage.getItem(RELOADED_AT)) || 0;
    if (Date.now() - last < 10_000) {
      return false;
    }
    sessionStorage.setItem(RELOADED_AT, String(Date.now()));
  } catch {
    // Without session storage (blocked), reload anyway.
  }
  window.location.reload();

  return true;
}

// The default theme, plus <Demo name="…" /> for live component demos (site/demos/), and
// <IconList /> for the icons of the Icons guide (site/public/icons/).
export default {
  extends: DefaultTheme,
  enhanceApp({ app }) {
    app.component('Demo', Demo);
    app.component('IconList', IconList);
    if (typeof window === 'undefined') {
      return;
    }
    // A component loaded on demand (the search box) reports a failed import to Vue.
    const next = app.config.errorHandler;
    app.config.errorHandler = (error, instance, info) => {
      if (isStaleImport(error) && reloadOnce()) {
        return;
      }
      if (next) {
        next(error, instance, info);
      } else {
        console.error(error);
      }
    };
    // Vite's own preloads, and imports outside Vue.
    window.addEventListener('vite:preloadError', (event) => {
      if (reloadOnce()) {
        event.preventDefault();
      }
    });
    window.addEventListener('unhandledrejection', (event) => {
      if (isStaleImport(event.reason) && reloadOnce()) {
        event.preventDefault();
      }
    });
  },
};
