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

| Method | Default | Use |
|---|---|---|
| `Tabs::make($id)` | an id of its own | The element's `id`. |
| `tab($id, $label, $content, $icon = null)` | **one tab at least** | A tab and its panel. `$id`: a letter, then letters, digits, `-` and `_`, unique. `$content`: text (escaped) or a `Stringable`: another component, `Html::raw()`. `$icon` is a [Bootstrap icon](../guide/icons)'s name, an `Icon`, or HTML you trust. |
| `label($label)` | none | The tab list's accessible name, e.g. "Account settings". |
| `active($id)` | the first tab | The tab selected first. |
| `style($style)` | `tabs` | `tabs`, `pills` or `underline`. |
| `justified($justified = true)` | off | Tabs share the full width, all as wide. |
| `fill($fill = true)` | off | Tabs share the full width, each as wide as its label. |
| `align($align)` | `start` | Where the tabs sit in their row: `start`, `center` or `end`. |
| `vertical($vertical = true)` | off | The tabs in a column beside their panels. |
| `rememberInHash($remember = true)` | off | Keeps the selected tab in the URL hash (`#security`), so links and reloads open it. |

## Accessibility

`tablist`, `tab` and `tabpanel` roles with `aria-controls`, `aria-selected` and `aria-labelledby`. Left and Right arrows, Home and End move between tabs, and only the selected tab is in the Tab order. A vertical list says so (`aria-orientation="vertical"`), and Up and Down move between its tabs too. In Windows High Contrast, the selected tab has a line in the system color: under it, or on the panels' side of a vertical list. Bootstrap's JavaScript (`bootstrap.bundle.js`) switches the panels: without it only the selected panel is shown.
