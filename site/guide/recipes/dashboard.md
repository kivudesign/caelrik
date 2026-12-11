# A dashboard

A page of key figures and widgets: four figures at the top, then a sales chart with periods (this week, this month, this year), a figure of the day, and the latest orders. Each user can arrange and resize the widgets, and finds them as they left them.

You will use: [Stats and Stat](../../components/stats), [Chart](../../components/chart) and its [periods](../../components/chart#periods-and-actions), [TileLayout](../../components/tilelayout), and a small [Grid](../../components/grid).

## 1. The key figures

```php
use Caelrik\Ui\Components\Stat;
use Caelrik\Ui\Components\Stats;

$kpis = Stats::make('kpis')->heading('This month')->columns(4)->add(
    Stat::make('kpi-revenue')->label('Revenue')->value('$12,400')
        ->trend(12.5, 'vs last month')->sparkline([8, 9, 12, 11, 14, 13, 16])->link('/reports/revenue'),
    Stat::make('kpi-orders')->label('Orders')->value(312)
        ->trend(-3, 'vs last month')->sparkline([30, 34, 31, 29, 28], bar: true),
    Stat::make('kpi-customers')->label('New customers')->value(48)->trend(6, 'vs last month', '')
        ->icon('people', position: 'start'),
    Stat::make('kpi-tickets')->label('Open tickets')->value(18)->goodWhen('down')->trend(-4, 'vs last week', '')
        ->color('warning')->icon('life-preserver', position: 'start'),
);
```

- **`heading()`** titles the row ("This month"), and names it for screen readers.
- **`trend()`** says the change in words ("Up 12.5%"), not only with an arrow; its third argument is the unit (`''` for a count, `%` by default). `goodWhen('down')` makes a fall good news: fewer open tickets are shown in green.
- **`sparkline()`** draws the last values; `bar: true` as bars. **`link()`** makes the whole figure a link to its report.
- **`icon()`** at the `start` puts the icon in a tinted square beside the figure.

Give them your figures: the values of the month, and those of the month before for the trend.

## 2. A chart with periods

```php
use Caelrik\Ui\Components\Chart;

$sales = Chart::make('sales')->type('bar')->title('Sales', visible: false)->height(320)
    ->periods(['week' => 'This week', 'month' => 'This month', 'year' => 'This year'], default: 'month')
    ->ajax();
[$labels, $values] = salesByPeriod($sales->period($_GET));   // your query: labels and totals
$sales->labels($labels)->dataset('Sales', $values);
```

- **`periods()`** shows the periods top right of the chart, as buttons (or a dropdown with `display: 'dropdown'`). They are links: `?period=week`.
- **`period($_GET)`** is the period asked for: `month` (the default) when there is none, or an unknown one.
- **`ajax()`**: choosing a period updates this chart only. The page is asked again for that period, and its chart takes this one's place; the address keeps `?period=week`, so a reload or Back shows the same. Without JavaScript, the link opens the page with that period.
- **`title(..., visible: false)`**: the tile around it shows the title, so the chart's own is for screen readers only.

With an endpoint for the chart's data instead, use `url()`: see [periods from an endpoint](../../components/chart#periods-and-actions).

## 3. The widgets

```php
use Caelrik\Ui\Components\Grid;
use Caelrik\Ui\Components\TileLayout;

$dashboard = TileLayout::make('dashboard')->columns(3)->addClass('mt-4')
    ->tile('sales', 'Sales', $sales, cols: 2, rows: 2)
    ->tile('visits', 'Visits', Stat::make('tile-visits')->label('Visits today')->value(1204)
        ->trend(8, 'vs yesterday')->sparkline([900, 1010, 980, 1100, 1204]), titleVisible: false)
    ->tile('orders', 'Latest orders', Grid::make('latest-orders')->caption('Latest orders', visuallyHidden: true)
        ->column('ref', 'Order')->column('customer', 'Customer')->column('total', 'Total')
        // In the order given, without paging or search: a widget, not a table to work in.
        ->rows(latestOrders())->searchable(false)->options(['paging' => false, 'info' => false, 'order' => []]))
    ->reorderable()->resizable()->remember();
```

```php
<h1>Dashboard</h1>
<?= $kpis ?>
<?= $dashboard ?>
```

- **A tile** is a region named by its title, as wide (`cols`) and as high (`rows`) as you say, on a grid of `columns(3)`. On a phone, the tiles are one under the other.
- **`titleVisible: false`**: the visits figure says what it is, so its tile has no header; the title stays for screen readers.
- **`reorderable()` and `resizable()`**: each tile has an **Arrange** button, with Move earlier, Move later, Narrower, Wider, Shorter and Taller, the arrow keys, and dragging. **`remember()`** keeps each user's layout in their browser; to keep it on your server, listen to `caelrik:change` (see [Saving the layout](../../components/tilelayout#saving-the-layout)).
- **The latest orders** are a grid without paging, search or sorting at first: [DataTables options](../../components/grid#options) through `options()`.

## Good to know

- **The figures change with the data**, not on their own: the page shows what it had when it was built. To follow live figures, give a chart or a gauge a `url()` and `refresh()` (see [Chart](../../components/chart) and [Gauge](../../components/gauge)), or update a figure from your script with `Caelrik.updateChart()`.
- **The example app's dashboard** shows figures, a chart and an agenda from the example's own data: [open it](https://kivudesign.github.io/caelrik/example/), and read [`examples/plain/pages/dashboard.php`](https://github.com/kivudesign/caelrik/blob/main/examples/plain/pages/dashboard.php).
