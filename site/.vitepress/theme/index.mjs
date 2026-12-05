import DefaultTheme from 'vitepress/theme';
import Demo from './components/Demo.vue';
import IconList from './components/IconList.vue';
import './custom.css';

// The default theme, plus <Demo name="…" /> for live component demos (site/demos/), and
// <IconList /> for the icons of the Icons guide (site/public/icons/).
export default {
  extends: DefaultTheme,
  enhanceApp({ app }) {
    app.component('Demo', Demo);
    app.component('IconList', IconList);
  },
};
