<?php

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Chart;

// Sales by period: the period chosen top right goes with the chart's request (url()), and the
// chart follows in place. The page and the endpoint use this same definition: period() reads
// the period asked for, or the default, and the data is built for it. Here the documentation
// answers the requests itself.
$chart = Chart::make('sales-periods')->type('bar')->title('Sales')->height(300)
    ->periods([
        'today' => 'Today',
        'week' => 'This week',
        'month' => 'This month',
        'year' => 'This year',
    ], default: 'week')
    ->actions(Action::link('report', 'Full report', '#sales-report')->icon('box-arrow-up-right', 'end'))
    ->url('demo-api/chart/sales');

$period = $chart->period($_GET);
$labels = [
    'today' => ['8h', '10h', '12h', '14h', '16h', '18h'],
    'week' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
    'month' => ['Week 1', 'Week 2', 'Week 3', 'Week 4'],
    'year' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
][$period];
$scale = ['today' => 12, 'week' => 140, 'month' => 900, 'year' => 3800][$period];
$sales = array_map(
    static fn (int $index): int => (int) round($scale * (1 + 0.35 * sin($index * 1.3))),
    array_keys($labels),
);

return $chart->labels($labels)->dataset('Sales', $sales);
