# Tabs

Bootstrap 5 tabs following the WAI-ARIA tabs pattern.

<Demo name="tabs" />

<<< @/demos/tabs.php

## Looks

Tabs, pills or an underline (`style()`), across the width or aligned, or in a column beside their panels:

<Demo name="tabs-looks" :min-height="620" />

<<< @/demos/tabs-looks.php

- **`justified()`**: the tabs share the full width, all as wide as each other.
- **`fill()`**: the tabs share the full width, each as wide as its label needs.
- **`align('center')`** or **`align('end')`**: where the tabs sit in their row, when they do not take the full width.
- **`vertical()`**: the tabs in a column beside their panels. Where there is no room beside the column, the panels go under it. Pills keep their look; tabs open towards their panel, and the underline is on the panels' side.

## Options

| Method | Use |
|---|---|
| `tab($id, $label, $content)` | A tab and its panel. Content is text (escaped) or a `Stringable`: another component, `Html::raw()`. |
| `label($label)` | The tab list's accessible name, e.g. "Account settings". |
| `active($id)` | The tab selected first (default: the first one). |
| `style('tabs' \| 'pills' \| 'underline')` | The look (default: `tabs`). |
| `justified()`, `fill()` | Tabs sharing the full width: all as wide, or each as wide as its label. |
| `align('start' \| 'center' \| 'end')` | Where the tabs sit in their row (default: `start`). |
| `vertical()` | The tabs in a column beside their panels. |
| `rememberInHash()` | Keeps the selected tab in the URL hash (`#security`), so links and reloads open it. |

## Accessibility

`tablist`, `tab` and `tabpanel` roles with `aria-controls`, `aria-selected` and `aria-labelledby`. Left and Right arrows, Home and End move between tabs, and only the selected tab is in the Tab order. A vertical list says so (`aria-orientation="vertical"`), and Up and Down move between its tabs too. In Windows High Contrast, the selected tab has a line in the system color: under it, or on the panels' side of a vertical list. Bootstrap's JavaScript (`bootstrap.bundle.js`) switches the panels: without it only the selected panel is shown.
