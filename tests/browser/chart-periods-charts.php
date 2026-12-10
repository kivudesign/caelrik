<?php

/**
 * The charts of chart-periods-page.php, for the period the query asks for: the page and the
 * sales endpoint (GET /chart-periods/sales) use these same definitions.
 *
 * @return callable(array<string, mixed>): array{sales: Chart, visits: Chart}
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Chart;

return static function (array $query): array {
    $labels = ['week' => ['Mon', 'Tue', 'Wed'], 'month' => ['Week 1', 'Week 2'], 'year' => ['Jan', 'Feb', 'Mar', 'Apr']];

    $sales = Chart::make('sales')->type('bar')->title('Sales')->height(240)
        ->periods(['week' => 'This week', 'month' => 'This month', 'year' => 'This year'])
        ->actions(Action::link('report', 'Full report', '/report'))
        ->url('/chart-periods/sales');
    $period = $sales->period($query);
    $sales->labels($labels[$period])->dataset('Sales', range(1, count($labels[$period])));

    $visits = Chart::make('visits')->type('line')->title('Visits')->height(240)
        ->periods(['week' => 'This week', 'month' => 'This month', 'year' => 'This year'], name: 'visits', display: 'dropdown')
        ->ajax();
    $period = $visits->period($query);
    $visits->labels($labels[$period])->dataset('Visits', range(10, 9 + count($labels[$period])));

    return ['sales' => $sales, 'visits' => $visits];
};
