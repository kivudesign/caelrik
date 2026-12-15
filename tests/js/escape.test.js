import { escapeHtml } from '../../resources/js/escape.js';

test('escapeHtml neutralizes markup and quotes', () => {
  expect(escapeHtml(`Tom & Jerry <img src=x onerror="alert('x')">`))
    .toBe('Tom &amp; Jerry &lt;img src=x onerror=&quot;alert(&#39;x&#39;)&quot;&gt;');
  expect(escapeHtml(5)).toBe('5');
});
