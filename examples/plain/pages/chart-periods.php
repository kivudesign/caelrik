<?php

/**
 * Charts by period: the periods top right of a chart, two ways. The documentation's demo loads
 * its data from an endpoint (url()); the visits chart has no endpoint: ajax() updates it in
 * place from this page, with ?visits= in the address, and its periods are a dropdown. Without
 * JavaScript, both open the page again with that period.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Components\Chart;
use Caelrik\Ui\Support\Html;

/** @var callable(string): list<mixed> $pageDemoComponents */

// No endpoint: the page builds the chart for the period asked for, and ajax() takes the chart
// from the page into this one when a period is chosen.
$visits = Chart::make('visits-periods')->type('line')->title('Visits')->height(300)
    // A name of its own: the page's other chart uses ?period=. A dropdown, where the other has buttons.
    ->periods(
        ['week' => 'This week', 'month' => 'This month', 'year' => 'This year'],
        name: 'visits',
        display: 'dropdown',
    )
    ->actions(Action::link('visits-report', 'Export', '/people.json')->icon('download'))
    ->ajax();
$visitsPeriod = $visits->period($_GET);
$visitsLabels = [
    'week' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
    'month' => ['Week 1', 'Week 2', 'Week 3', 'Week 4'],
    'year' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
][$visitsPeriod];
$visitsScale = ['week' => 820, 'month' => 5600, 'year' => 24000][$visitsPeriod];
$visits->labels($visitsLabels)->dataset('Visits', array_map(
    static fn (int $index): int => (int) round($visitsScale * (1 + 0.25 * cos($index * 0.9))),
    array_keys($visitsLabels),
), ['smooth' => true, 'areaStyle' => ['opacity' => 0.15]]);

$cards = [
    'From an endpoint: url()' => $pageDemoComponents('chart-periods')[0],
    'From this page: ajax()' => $visits,
];
$html = '';
foreach ($cards as $title => $item) {
    $html .= Html::tag('div', ['class' => 'col-xl-6'], (string) Card::make('card-' . $item->getId())
        ->addClass('h-100')->title($title, 2)->body($item));
}

return [
    'lead' => 'A period chosen top right of a chart updates it in place: from its data endpoint, or from the page '
        . 'itself without one. The address keeps the period, so a reload or Back shows the same.',
    'content' => Html::raw(Html::tag('div', ['class' => 'row g-4'], $html)),
];
