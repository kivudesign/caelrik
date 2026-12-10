# Stats and dashboards

Stat tiles show a figure with its trend and a sparkline. With a [tile layout](./tilelayout), a [chart](./chart) and a [grid](./grid), they make a dashboard.

<Demo name="stats" :min-height="900" />

<<< @/demos/stats.php

## Stat tiles

```php
Stat::make('revenue')
    ->label('Revenue')
    ->value('$12,400')                    // a string, or a number: 1204 shows "1,204"
    ->trend(12.5, 'vs last month')        // +12.5%; trend(-0.4, '', ' pts') for points
    ->goodWhen('down')                    // for costs, churn, waiting times
    ->sparkline([8, 9, 12, 11, 14, 13, 16])  // an area; sparkline($values, bar: true) for bars
    ->color('primary')                    // the sparkline's and the icon's color
    ->description('Paid invoices only.')
    ->link('/reports/revenue');           // the label links, its click area covers the tile
```

- **The trend is said in words**: "▲ Up 12.5% vs last month". The arrow is hidden from screen readers, and the color (green when good, red when bad) only repeats what the words say.
- **The sparkline** is a [Sparkline](./gauge) drawn by ECharts as an area, or as bars with `sparkline($values, bar: true)`, the width of the tile. Bars suit values counted per period (orders a day, sign-ups a week); an area suits a level that moves (revenue, a balance). Either way, hovering it shows each value. It is an image named after its values: "Revenue, last 7 values: from 8 to 16, lowest 8, highest 16." Its colors keep a 3:1 contrast in light and dark modes; in forced colors it keeps them, in a frame. Its id is the stat's followed by `-sparkline`: `Caelrik.updateChart('revenue-sparkline', [9, 12, 16])` gives it new values, and its name follows.
- **`labels(['up' => ..., 'down' => ..., 'flat' => ..., 'sparkline' => ...])`** translates them.

## Layouts

A stat's label, value, trend, description and sparkline are stacked. Two options place them otherwise:

```php
Stat::make('visitors')->label('Visitors')
    ->value(8420, inline: true)           // the value on the label's row, the trend under it
    ->trend(4.2, 'vs last week');

Stat::make('signups')->label('Sign-ups')->value(126)->trend(9, 'vs last week', '')
    ->sparkline([14, 18, 16, 21, 19, 22, 16], bar: true, inline: true);  // beside the text
```

- **`value($value, inline: true)`** puts the value at the end of the label's row, with the trend attached under it. The description and the sparkline follow, the tile's width. On a narrow tile, the value wraps under the label.
- **`sparkline($values, inline: true)`** puts the sparkline beside the text: the label, value, trend and description stay one stacked block, and `value()`'s `inline` has no effect. Without values, the stat is stacked.
- Screen readers read the label, the value and the trend in that order, whatever the layout.

### Icons

```php
Stat::make('members')->label('Members')->value(48)->icon('people');                      // small, before the label
Stat::make('members')->label('Members')->value(48)->icon('people', position: 'start');   // a square at the left
Stat::make('projects')->label('Projects')->value(12)->icon('kanban', position: 'end');   // a square at the right
```

- **`label`** (the default): a small icon before the label, in the stat's color.
- **`start`** and **`end`**: the label stays on top, and under it the icon is in a square tinted with the stat's color, beside the value, trend and description. The square is as high as they are, from 2.5rem to 5rem, and centred on them; the icon is half its size. A sparkline under them keeps the tile's width. With `value($value, inline: true)`, the value is on the label's row: the square is beside that row and the description.
- **With an inline sparkline**, the sparkline takes the end: the square goes at the `start`. `end` there throws a `LogicException` when the stat renders.
- The icon is decorative (hidden from screen readers): the label says what the figure is. Its colors keep 3:1 against the tint, in light and dark mode.

## A row of stats

```php
Stats::make('kpis')->heading('This month')->columns(4)->add($revenue, $orders, $churn, $tickets);
```

A list with 1 to 6 columns on large screens, two on tablets and one on phones. Screen readers say "This month, list, 4 items", from its name:

- **`heading('This month', level: 2)`** shows a heading (h2 to h6) before the list, and the heading names it.
- **`label('This month')`** names it for screen readers only, when the page already says what the stats are.

## Methods

### Stat

| Method | Default | Use |
|---|---|---|
| `Stat::make($id)` | an id of its own | The tile's `id`; its sparkline's is `{id}-sparkline`. |
| `label($label)` | **required** | What the figure is ("Revenue"), above it. |
| `value($value, $inline = false)` | none | The figure: a string as it is (`'$12,400'`), or a number written with thousands separators and up to 2 decimals. `inline: true` puts it on the label's row. |
| `trend($change, $text = '', $suffix = '%')` | none | The change against a previous period: `12.5` for +12.5%, negative for a fall. `$text` says what it compares with ("vs last month"), `$suffix` its unit (`''` for a count, `' pts'` for points). |
| `goodWhen($direction)` | `'up'` | `'up'`: a rise is green. `'down'`: a fall is green (costs, churn, waiting times). |
| `sparkline($values, $bar = false, $inline = false)` | none | Two or more numbers, oldest first: an area, or bars with `bar: true`. `inline: true` puts it beside the text. |
| `color($color)` | `primary` | The sparkline's and the icon's color: `primary`, `secondary`, `success`, `danger`, `warning`, `info` or `dark`. |
| `icon($icon, $position = 'label')` | none | An icon: a [Bootstrap icon](../guide/icons)'s name, an `Icon`, or HTML you trust. `$position`: `label` (before the label), `start` or `end` (a square beside the text). See [Icons](#icons). |
| `description($description)` | none | A short text under the figure. |
| `link($url)` | none | Makes the label a link covering the tile: a relative, `http` or `https` URL (others are left out). |
| `labels($labels)` | English | Translates `up`, `down`, `flat` and `sparkline` (the sparkline's name, with `{label}`, `{count}`, `{first}`, `{last}`, `{min}`, `{max}`). |

### Stats

| Method | Default | Use |
|---|---|---|
| `Stats::make($id)` | an id of its own | The list's `id`. |
| `add(...$stats)` | **at least one** | Adds `Stat` tiles, in order. |
| `columns($columns)` | `4` | Stats per row on large screens: 1 to 6. Two on tablets, one on phones. |
| `heading($heading, $level = 2)` | none | A visible heading before the list, which names it: h2 to h6. |
| `label($label)` | none | Names the list for screen readers only. |

## Dashboard widgets

A dashboard is a [tile layout](./tilelayout) whose tiles hold any component: a `Chart`, a `Grid`, a `Stat`, a `RecordView`.

```php
TileLayout::make('widgets')->columns(3)
    ->tile('sales', 'Sales by month', $chart, cols: 2, rows: 2)
    ->tile('visits', 'Visits', $visitsStat)
    ->tile('orders', 'Latest orders', $ordersGrid)
    ->reorderable()->resizable()->remember();
```

- **Charts follow their tile**: when a tile is resized, its chart redraws at the new size.
- **A stat in a tile** loses its own border, so tiles are not boxes in boxes.
