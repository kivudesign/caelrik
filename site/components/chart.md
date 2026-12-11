# Chart

Charts on [Apache ECharts 6](https://echarts.apache.org/), with a data table as their text alternative. Colors follow Bootstrap and the color mode, or an [ECharts theme](#themes).

<Demo name="chart" :min-height="360" />

<<< @/demos/chart.php

## How a chart is built

A chart is made of **labels** and **datasets**:

- **Labels** are the names along the chart: the categories under a line or bar chart (`'Jan'`, `'Feb'`…), the slices of a pie, the axes of a radar.
- **A dataset** is one series of numbers, with a name: one line, one color of bars, one ring of a doughnut. It has **one value per label**, in the same order. Its name is shown in the legend and the tooltip.

```php
use Caelrik\Ui\Components\Chart;

echo Chart::make('revenue')                // its id
    ->type('line')                         // the default
    ->title('Revenue per region')          // its name, shown above it
    ->labels(['Jan', 'Feb', 'Mar'])        // 3 labels…
    ->dataset('North', [1200, 1900, 1500]) // …3 values per dataset
    ->dataset('South', [900, 1100, 1700]);
```

The chart prints a `<figure>`. The bundle draws the chart in it with ECharts, and a visually hidden table under it holds the same numbers, for screen readers. Without JavaScript, only that table is there.

::: tip Caelrik's datasets are not ECharts' `dataset`
ECharts has a component also called [`dataset`](https://echarts.apache.org/en/option.html#dataset), a table that series read from. Caelrik's `dataset()` is not that: it adds **one series** to the chart. You do not need ECharts' `dataset` to draw a chart with Caelrik.
:::

### The values each chart type takes

| `type()` | Labels are | Each dataset is | A value is |
|---|---|---|---|
| `line` (default) | The points along the x axis | A line | A number, or `null` for a gap |
| `bar` | The groups along the x axis | A color of bars, side by side with the others | A number, or `null` |
| `pie`, `doughnut` | The slices | A ring: a second dataset is a second ring inside the first | A number |
| `polarArea` | The slices: equal angles, the radius shows the value | A ring | A number |
| `radar` | The axes around the center | A shape over the axes | A number per axis |
| `scatter` | The points' names, in the data table (optional) | A set of points | A point: `[x, y]` or `['x' => 1, 'y' => 2]` |
| `bubble` | The points' names, in the data table (optional) | A set of bubbles | `[x, y, r]` or `['x' => 1, 'y' => 2, 'r' => 10]`: `r` is the radius, in pixels |
| `gauge` | The values' names, under each dial | A dial ([Gauges and live data](#gauges-and-live-data)) | A number |

- **Numbers**: integers or floats. Database drivers often return numbers as strings (`'1200.50'`): cast them (`(float) $row['total']`), or use `fromRows()`, which does.
- **Missing values**: `null` leaves a gap in a line and no bar in a bar chart. A dataset shorter than the labels ends early.
- **Many series**: each dataset takes the next color of the palette; on line, radar and scatter charts, also a symbol and a line dash of its own (see `patterns()`). The legend shows from two datasets on, and always on round charts.

## Dataset options

`dataset()` takes a third argument: options for **this series only**. They are [ECharts series options](https://echarts.apache.org/en/option.html#series), written as a PHP array.

```php
->dataset('2026', $revenue, ['smooth' => true, 'areaStyle' => ['opacity' => 0.15]])
->dataset('Target', $target, ['lineStyle' => ['type' => 'dashed']])
```

### Reading ECharts' documentation

ECharts documents its options as JavaScript objects. The same option in PHP is an array with the same keys:

| In ECharts' documentation | In PHP |
|---|---|
| `smooth: true` | `'smooth' => true` |
| `areaStyle: { opacity: 0.15 }` | `'areaStyle' => ['opacity' => 0.15]` |
| `markLine: { data: [{ type: 'average' }] }` | `'markLine' => ['data' => [['type' => 'average']]]` |
| `formatter: '{value} €'` | `'formatter' => '{value} €'` |
| `formatter: function (value) { … }` | Not possible: options go to the browser as JSON, which has no functions. Use a string template, or set it on [the ECharts instance](#the-echarts-instance). |

The series options are on the page of each series type: a line chart's are under [series-line](https://echarts.apache.org/en/option.html#series-line), a bar chart's under [series-bar](https://echarts.apache.org/en/option.html#series-bar). Pie, doughnut and polar area charts are ECharts [pie](https://echarts.apache.org/en/option.html#series-pie) series; scatter and bubble charts are [scatter](https://echarts.apache.org/en/option.html#series-scatter) series.

### Options you will use most

| Option | Chart types | Does |
|---|---|---|
| `'smooth' => true` | line | A curved line |
| `'step' => 'end'` | line | A step line (`'start'`, `'middle'` or `'end'`) |
| `'areaStyle' => ['opacity' => 0.15]` | line | Fills the area under the line |
| `'connectNulls' => true` | line | Joins the points on each side of a `null`, instead of a gap |
| `'stack' => 'total'` | line, bar | Stacks the datasets that have the same `stack` name |
| `'color' => '#0b5394'` | all | The series' color, instead of the palette's: check its contrast in light and dark mode |
| `'type' => 'line'` | bar | Draws this dataset as a line on a bar chart (a target over the bars) |
| `'barMaxWidth' => 32` | bar | The widest a bar can be, in pixels |
| `'lineStyle' => ['type' => 'dashed']` | line, radar | A dashed (`'dashed'`) or dotted (`'dotted'`) line |
| `'markLine' => ['data' => [['type' => 'average']]]` | line, bar | A line at the average (`'min'`, `'max'`, or a value: `['yAxis' => 100]`) |
| `'markPoint' => ['data' => [['type' => 'max']]]` | line, bar | A pin on the highest (or lowest) value |
| `'label' => ['show' => true, 'position' => 'top']` | line, bar, scatter | Writes each value on the chart: above (`'top'`) or inside (`'inside'`) a bar, next to a point |

ECharts' `label` is the only option whose name Caelrik also uses: in the data sent to the browser, a dataset's `label` is its name. `dataset()` puts ECharts' `label` under the dataset's `series` key instead, and the chart merges `series` into the series. An endpoint does the same: `{"label": "Sales", "data": [3, 5], "series": {"label": {"show": true}}}`.

`markLine`, `markPoint` and `markArea` load a second chunk of ECharts, only on the charts that use them (see [More chart types](#more-chart-types)).

## Data from rows

`fromRows()` builds the labels and the datasets from rows: an array of arrays, such as a database result.

```php
// SELECT month, revenue, costs FROM monthly_totals ORDER BY month
$rows = [
    ['month' => 'Jan', 'revenue' => '1200.50', 'costs' => '800'],
    ['month' => 'Feb', 'revenue' => '1900.00', 'costs' => '950'],
];

Chart::make('sales')->type('line')->title('Sales')
    ->fromRows($rows, 'month', ['revenue' => 'Revenue', 'costs' => 'Costs']);
```

- The second argument is the field that gives each row's label: here `month`, so the labels are `Jan`, `Feb`.
- The third maps each field to the name of its dataset: `revenue` becomes the dataset "Revenue", `costs` "Costs".
- Numeric strings (`'1200.50'`, as database drivers return them) become numbers. Any other value, or a missing field, becomes `null`.
- Fields can be nested: `'totals.revenue'` reads `$row['totals']['revenue']`.
- Rows can be any iterable: an array, a generator, a Laravel collection (`$query->get()->toArray()`) or a Doctrine result (`getArrayResult()`).
- `fromRows()` replaces the labels and datasets given before. To give a dataset its options, add it with `dataset()` instead.

## Data from an endpoint

With `url()`, the chart loads its data from your endpoint when the page opens. The endpoint answers JSON, with the labels and the datasets under `data`:

```json
{
  "data": {
    "labels": ["Mon", "Tue", "Wed"],
    "datasets": [
      { "label": "Sign-ups", "data": [12, 19, 7] }
    ]
  }
}
```

Build it with the same methods, and `toData()`:

::: code-group

```php [Plain PHP]
// The page
echo Chart::make('signups')->type('bar')->title('Sign-ups per day')
    ->url('/stats/signups');

// GET /stats/signups: $rows is your query's result, as arrays
$data = Chart::make()->fromRows($rows, 'day', ['total' => 'Sign-ups'])->toData();
header('Content-Type: application/json');
echo json_encode(['data' => $data]);
```

```php [Laravel]
// The page: <x-caelrik :component="$chart" /> in its Blade view
$chart = Chart::make('signups')->type('bar')->title('Sign-ups per day')
    ->url(route('stats.signups'));

// routes/web.php
Route::get('/stats/signups', function () {
    $rows = Signup::query()->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')
        ->groupBy('day')->orderBy('day')->get()->toArray();

    return response()->json([
        'data' => Chart::make()->fromRows($rows, 'day', ['total' => 'Sign-ups'])->toData(),
    ]);
})->name('stats.signups');
```

```php [Symfony]
// The page: {{ caelrik(chart) }} in its Twig template
$chart = Chart::make('signups')->type('bar')->title('Sign-ups per day')
    ->url($this->generateUrl('stats_signups'));

// In a controller
#[Route('/stats/signups', name: 'stats_signups')]
public function signups(SignupRepository $signups): JsonResponse
{
    $rows = $signups->countPerDay(); // your query: [['day' => '2026-12-01', 'total' => 12], ...]

    return $this->json([
        'data' => Chart::make()->fromRows($rows, 'day', ['total' => 'Sign-ups'])->toData(),
    ]);
}
```

:::

- **What the endpoint sets, and what the page sets**: the endpoint sends only labels and datasets. The type, the title, the height and `options()` stay on the page's chart.
- **Dataset options**: those given on the page's datasets are kept when the data arrives, matched by position (the first dataset's to the first dataset). The endpoint can also send its own, in each dataset (`{"label": "Sign-ups", "data": [...], "smooth": true}`).
- **Before it answers**: the chart is empty, unless the page's chart has datasets too: they are drawn first, then replaced.
- **Live data**: `refresh(10)` loads the data again every 10 seconds (see [Gauges and live data](#gauges-and-live-data)).
- **The request**: a `GET` with `Accept: application/json` and the page's cookies, so the user's session applies. Check who may read the endpoint, as for any page.
- **Errors**: if the request fails, or the answer is not JSON with `data`, the chart stays as it was and the browser's console says why.

## Chart options

`options()` takes [ECharts options](https://echarts.apache.org/en/option.html) for the **whole chart**: its axes, legend, tooltip, grid, zoom… They are merged last, over what Caelrik builds, so they win.

```php
Chart::make('revenue')
    ->type('line')
    ->title('Revenue')
    ->labels($months)
    ->dataset('2026', $revenue, ['smooth' => true, 'areaStyle' => ['opacity' => 0.15]])
    ->dataset('Target', $target, [
        'lineStyle' => ['type' => 'dashed'],
        'markLine' => ['data' => [['type' => 'average']]],
    ])
    ->options([
        'yAxis' => ['axisLabel' => ['formatter' => '{value} €'], 'minInterval' => 1],
        'legend' => ['top' => 'bottom'],
        'dataZoom' => [['type' => 'inside'], ['type' => 'slider']],
        'toolbox' => ['feature' => ['saveAsImage' => []]],
    ]);
```

- **Dataset options or chart options?** What belongs to one series (its color, smoothing, stacking) goes in its dataset's options. What belongs to the chart (axes, legend, tooltip, zoom) goes in `options()`.
- **How they merge**: objects are merged key by key, so `'yAxis' => ['axisLabel' => [...]]` changes the labels and keeps Caelrik's axis colors. A list replaces Caelrik's list: give `'yAxis' => [[...], [...]]` and you set both axes yourself, colors included.
- **`series` in `options()`** switches the chart to series of your own (see [More chart types](#more-chart-types)): the datasets are then not drawn.

### Recipes

| You want | Write |
|---|---|
| A unit on the y axis | `->options(['yAxis' => ['axisLabel' => ['formatter' => '{value} €']]])` |
| A name on an axis | `->options(['yAxis' => ['name' => 'Revenue'], 'xAxis' => ['name' => 'Month']])`: in the page's text color |
| Values written on the bars | `['label' => ['show' => true, 'position' => 'top']]` in a dataset's options |
| Whole numbers only on the y axis | `->options(['yAxis' => ['minInterval' => 1]])` |
| Stacked bars | `['stack' => 'total']` in each dataset's options |
| Horizontal bars | `->type('bar')->options(['xAxis' => ['type' => 'value'], 'yAxis' => ['type' => 'category', 'data' => $labels]])` |
| A target line over bars | `->dataset('Target', $target, ['type' => 'line'])` on a bar chart |
| The legend at the bottom, or none | `->options(['legend' => ['top' => 'bottom']])`, `->options(['legend' => ['show' => false]])` |
| Percentages in a pie's tooltip | `->options(['tooltip' => ['formatter' => '{b}: {c} ({d}%)']])` |
| Zoom on a long series | `->options(['dataZoom' => [['type' => 'inside'], ['type' => 'slider']]])` |
| A "save as image" button | `->options(['toolbox' => ['feature' => ['saveAsImage' => []]]])` |

## Periods and actions

Dashboard charts often let the user choose a period, top right: today, this week, this month. `periods()` adds those choices, and `actions()` adds buttons beside them (a full report, an export).

<Demo name="chart-periods" :min-height="420" />

<<< @/demos/chart-periods.php

```php
$chart = Chart::make('sales')->type('bar')->title('Sales')
    ->periods(['today' => 'Today', 'week' => 'This week', 'month' => 'This month'], default: 'week')
    ->actions(Action::link('report', 'Full report', '/reports/sales'));

$period = $chart->period($_GET);          // 'today', 'week' or 'month': the default when none or unknown
$chart->fromRows($sales->forPeriod($period), 'day', ['total' => 'Sales']);
```

- **The choices** are links in a named group ("Period"), the chosen one marked (`aria-current`) and filled. Each adds `?period=key` to the page's address and keeps its other parameters.
- **As a dropdown**: `periods([...], display: 'dropdown')` shows one button that says the period chosen ("This week ▾", read "Period: This week"), which opens the list of periods: for many choices, or a narrow chart. It is a native disclosure, so it opens without JavaScript too; Escape, a click elsewhere or choosing a period closes it, and its button keeps the focus. The chosen period is bold on a tint, not by color alone.
- **`period($query)`** reads the period the request asks for, checked against the choices: the default when there is none or an unknown one. Build the data for it.
- **The title** moves into the header, on the left, written by the page instead of ECharts.

How a chosen period reaches the chart:

| | Without JavaScript, or neither below | With `url()` | With `ajax()` |
|---|---|---|---|
| What happens | The page opens again with `?period=week` | The chart asks its endpoint again, with `?period=week` | The page with `?period=week` is fetched in the background, and its chart takes this one's place |
| What you write | `period($_GET)`, and the data for it | The same, in the endpoint too: it uses the same chart definition | Only `period($_GET)` on the page: no endpoint |
| Reloaded | The whole page | The data | The chart |

```php
// With url(): the endpoint uses the same definition, and answers the period asked for.
function salesChart(array $query, SalesRepository $sales): Chart
{
    $chart = Chart::make('sales')->type('bar')->title('Sales')->url('/stats/sales')
        ->periods(['week' => 'This week', 'month' => 'This month']);

    return $chart->fromRows($sales->forPeriod($chart->period($query)), 'day', ['total' => 'Sales']);
}

echo salesChart($_GET, $sales);                                          // the page
echo json_encode(['data' => salesChart($_GET, $sales)->toData()]);       // GET /stats/sales?period=month

// With ajax(): no endpoint. The page builds the chart for the period asked for.
$visits = Chart::make('visits')->title('Visits')->periods([...])->ajax();
$visits->fromRows($stats->visits($visits->period($_GET)), 'day', ['count' => 'Visits']);
```

- **The address follows**: `?period=week` is in the address bar, so a reload, a shared link or Back shows the same period. Back and Forward bring each chart back to the period of that address.
- **Several charts with periods on one page**: give each its own parameter, `periods([...], name: 'visits')`, so that each keeps its own choice in the address.
- **`refresh()`** keeps the chosen period.
- **Each change** fires `caelrik:periodchange` with `{period}` on a chart with `url()`, so the rest of a dashboard can follow; with `ajax()`, the new chart fires `caelrik:updated`.
- **Accessibility**: the group is named (`periods(label: 'Période')`), the chosen period is said as current, and once the chart has its new data a status region says "Sales: This week". While it loads, the chart is `aria-busy`. Focus stays on the period chosen.
- **If loading fails**, the link opens the page with that period, as without JavaScript.

`ajax()` is the same as [`Action::ajax()`](./actions#updating-a-part-of-the-page), which updates any element of the page from a link.

## Methods

| Method | Default | Use |
|---|---|---|
| `Chart::make($id)` | an id of its own | The element's `id`: letters, digits, `-` and `_`, starting with a letter. Give one to find the chart from JavaScript. |
| `type($type)` | `line` | `line`, `bar`, `pie`, `doughnut`, `radar`, `polarArea`, `scatter`, `bubble` or `gauge`. See [the values each chart type takes](#the-values-each-chart-type-takes). |
| `title($title, $visible = true)` | none | The chart's accessible name, shown above it unless `$visible` is false. Always set one. |
| `labels($labels)` | `[]` | The labels: a list of strings or numbers. |
| `dataset($label, $data, $options = [])` | | Adds a series: its name, its values (one per label), and its [options](#dataset-options). |
| `fromRows($rows, $labelField, $series)` | | Labels and datasets from rows: see [Data from rows](#data-from-rows). |
| `url($url)` | none | Loads labels and datasets from an endpoint: see [Data from an endpoint](#data-from-an-endpoint). |
| `refresh($seconds)` | none | With `url()`: loads the data again every `$seconds` (1 or more), not while the page is hidden. |
| `texts($texts)` | English | Translates the chart's own texts (`Chart::TEXTS`): `loadFailed` and `retry`, which the chart shows above its drawing when `url()` fails (see [When an endpoint fails](../guide/data#when-an-endpoint-fails)). `labels()` is the data's. |
| `toData()` | | The labels and datasets as an array, for the endpoint's answer. |
| `height($pixels)` | | A fixed height. Without it the chart is twice as wide as high, or square for pie, doughnut, polar area, radar and gauge charts. |
| `patterns($enabled = true)` | on for line, radar, scatter | Tells series apart without color: a symbol and a line dash per series on line, radar and scatter charts, fill patterns on bars and slices. |
| `theme($theme, $dark = null)` | the page's colors | An ECharts theme, and one for dark mode: see [Themes](#themes). |
| `renderer($renderer)` | `svg` | `svg` (sharp at any zoom and in print) or `canvas` (faster with many thousands of points). |
| `options($options)` | `[]` | ECharts options for the whole chart: see [Chart options](#chart-options). Calling it again merges into the options given before. |
| `periods($periods, $default = null, $name = 'period', $label = 'Period', $display = 'buttons')` | none | Choices of period above the chart: `['week' => 'This week']`. A key is letters, digits, `-` and `_`. `$display`: `buttons` or `dropdown`. See [Periods and actions](#periods-and-actions). |
| `period($query)` | the default | Reads the period the request asks for (`$_GET`), checked against the choices. |
| `actions(...$actions)` | none | [Actions](./actions) above the chart, after the periods. |
| `ajax($ajax = true)` | off | A period updates the chart in place from the page itself, without an endpoint. |
| `addClass(...$classes)`, `attribute($name, $value)` | | Classes and attributes on the `<figure>`. |

## More chart types

<Demo name="chart-more" :min-height="1000" />

<<< @/demos/chart-more.php

Through `options()`, a chart can be any of these ECharts series: `heatmap`, `treemap`, `sunburst`, `funnel`, `sankey`, `candlestick`, `boxplot` and `gauge`, with the `dataZoom`, `visualMap`, `toolbox`, `calendar`, `dataset`, `polar`, `markLine`, `markPoint` and `markArea` components. Give the series in `options()`: Caelrik then keeps your series and axes, and adds the page's colors, the title, the tooltip and the accessibility settings.

```php
Chart::make('busy')
    ->title('Busy hours')
    ->height(300)
    ->options([
        'xAxis' => ['type' => 'category', 'data' => ['Mon', 'Tue', 'Wed']],
        'yAxis' => ['type' => 'category', 'data' => ['9h', '12h', '15h']],
        'visualMap' => ['min' => 0, 'max' => 10, 'orient' => 'horizontal', 'left' => 'center', 'bottom' => 0],
        'grid' => ['bottom' => 64],
        'series' => [['type' => 'heatmap', 'name' => 'Visits', 'data' => [[0, 0, 5], [1, 1, 9], [2, 2, 2]]]],
    ]);
```

These types and components are in a second chunk (about 95 KB gzipped), which only the charts that use them load. A chart of the types above, without them, loads the chart chunk alone (about 215 KB gzipped). 3D charts, maps of countries (which need your own GeoJSON) and graph layouts are not bundled.

A chart drawn from its own series has no automatic data table: add a table of the same numbers to the page (it can be `visually-hidden`), as the text alternative.

## Gauges and live data

A gauge is ECharts' own: a value on a dial, with its needle, its scale and a moving number. `refresh()` loads the chart's data again every few seconds from `url()`: the dial moves to each new value, and the data table follows. This one is answered by the documentation itself.

<Demo name="chart-gauge" :min-height="340" />

<<< @/demos/chart-gauge.php

```php
Chart::make('cpu')->type('gauge')->title('CPU load', true)
    ->labels(['CPU'])                                   // the value's name, under it
    ->dataset('Load', [72], [                           // its first value, and ECharts' gauge options
        'min' => 0, 'max' => 100,
        'detail' => ['formatter' => '{value}%'],
    ])
    ->url('/stats/cpu')                                 // {"data": {"labels": ["CPU"], "datasets": [{"label": "Load", "data": [81]}]}}
    ->refresh(5);                                       // every 5 seconds, not while the page is hidden
```

- **One gauge per dataset**, side by side, each named by its label. A dataset's third argument is ECharts' gauge series options (`min`, `max`, `startAngle`, `detail`, `pointer`, `progress`, `axisLine`...): they stay when new data arrives.
- **With `url()`**, the datasets given in PHP are the first values (and the data table's), until the endpoint answers.
- **From your own script** (a WebSocket, a form): `Caelrik.updateChart('cpu', {labels: ['CPU'], datasets: [{label: 'Load', data: [81]}]})`. Any chart takes new data this way.
- The new value is animated, unless the user asked for less motion. Each new value is in the data table (for screen readers), but not announced: a value that changes every few seconds would interrupt them all the time.
- Without JavaScript, a gauge chart is its data table only. For a single value with colored bands, a target, a bar shape and a `meter` that says them, use the [Gauge component](./gauge): ECharts draws it too, and it is live the same way.

## Themes

Without a theme, charts use Caelrik's palette (`--caelrik-chart-1` to `6`), Bootstrap's text and grid colors and the page's font, in light and dark mode. `theme()` uses an ECharts theme instead:

```php
// A theme ECharts ships, by name
Chart::make('visits')->theme('vintage');

// One for light mode, one for dark mode (data-bs-theme="dark")
Chart::make('visits')->theme('macarons', 'dark');

// Your own: a JSON file from the ECharts Theme Builder
Chart::make('visits')->theme(json_decode(file_get_contents(__DIR__ . '/brand-theme.json'), true));

// A theme the page registers once, used by name
Chart::make('visits')->theme('brand');
```

```js
// Before or after the charts load: they pick it up when they start.
Caelrik.registerChartTheme('brand', { color: ['#0b5394', '#e69138', '#6aa84f'], backgroundColor: 'transparent' });
```

- **The themes ECharts ships**: `Chart::themes()` lists them: `azul`, `bee-inspired`, `blue`, `caravan`, `carp`, `cool`, `dark`, `dark-blue`, `dark-bold`, `dark-digerati`, `dark-fresh-cut`, `dark-mushroom`, `eduardo`, `forest`, `fresh-cut`, `fruit`, `gray`, `green`, `helianthus`, `infographic`, `inspired`, `jazz`, `london`, `macarons`, `macarons2`, `mint`, `rainbow`, `red`, `red-velvet`, `roma`, `royal`, `sakura`, `shine`, `tech-blue`, `v5` and `vintage`. Each is a small chunk (under 2 KB), loaded only by the charts that use it.
- **Your own theme**: design it with the [ECharts Theme Builder](https://echarts.apache.org/en/theme-builder.html) and download it as JSON. Its export (`{"version": 1, "themeName": ..., "theme": {...}}`) and a plain theme object are both read.
- **Contrast**: Caelrik's own colors are checked for contrast in light and dark mode. ECharts' themes are not: check yours, especially its text and axis colors, and use a light theme in light mode and a dark one in dark mode.
- An unknown name falls back to Caelrik's colors, with a warning in the console.

## The ECharts instance

Once the chart is ready, its ECharts instance is on its element: `document.getElementById('revenue').caelrik`, e.g. `.getOption()`, `.setOption({...})`, `.dispatchAction({...})` or `.on('click', handler)`. The element also fires `caelrik:ready` with the instance in `event.detail.instance`.

## Accessibility

- The chart is an image named by its title (`role="img"`), and a visually hidden data table holds the same numbers, also built for data loaded from `url()`.
- The data table has a row per label and a column per dataset. A scatter or bubble chart has a row per point instead, named by its label (or its number), with its `x`, `y` and `r` in columns; with several datasets, the row's name starts with its dataset's.
- Series can be told apart without color (WCAG 1.4.1): each line has its own symbol and dash, in the legend too, and `patterns()` fills bars and slices with patterns.
- No animation when the user asks for reduced motion.
- The tooltip is drawn by ECharts, not as HTML, so it works under a strict Content Security Policy (`style-src 'self'`).
- Neither the chart nor its tooltip can be explored with the keyboard: the data table is how keyboard and screen reader users read the values.
