# Tabs

Bootstrap 5 tabs following the WAI-ARIA tabs pattern.

<Demo name="tabs" />

<<< @/demos/tabs.php

## Looks

`style()` gives tabs (the default), pills or an underline. The tabs can also share the full width, sit in the middle or at the end of their row, or stand in a column beside their panels.

### Across the width

`justified()`: every tab as wide as the others. `fill()` shares the width too, each tab as wide as its label needs.

<Demo name="tabs-justified" :min-height="140" />

<<< @/demos/tabs-justified.php

### Centered or at the end

`align('center')` or `align('end')`, for tabs that do not take the full width.

<Demo name="tabs-centered" :min-height="140" />

<<< @/demos/tabs-centered.php

### Vertical pills

`vertical()`: the tabs in a column beside their panels, and Up and Down move between them. Where there is no room beside the column, the panels go under it.

<Demo name="tabs-vertical" :min-height="200" />

<<< @/demos/tabs-vertical.php

### Vertical tabs

The same column in the tabs look: the selected tab opens towards its panel. With `style('underline')`, the line is on the panels' side.

<Demo name="tabs-vertical-tabs" :min-height="200" />

<<< @/demos/tabs-vertical-tabs.php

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
