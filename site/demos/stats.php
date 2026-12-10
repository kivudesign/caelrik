<?php

use Caelrik\Ui\Components\Chart;
use Caelrik\Ui\Components\Grid;
use Caelrik\Ui\Components\Stat;
use Caelrik\Ui\Components\Stats;
use Caelrik\Ui\Components\TileLayout;

return [
    Stats::make('kpis')->heading('This month')->columns(4)->add(
        Stat::make('kpi-revenue')->label('Revenue')->value('$12,400')
            ->trend(12.5, 'vs last month')->sparkline([8, 9, 12, 11, 14, 13, 16]),
        Stat::make('kpi-orders')->label('Orders')->value(312)
            ->trend(-3, 'vs last month')->sparkline([30, 34, 31, 29, 28], bar: true),
        Stat::make('kpi-churn')->label('Churn')->value('2.1%')->goodWhen('down')
            ->trend(-0.4, 'vs last month', ' pts')->sparkline([2.6, 2.4, 2.3, 2.1])->color('success'),
        Stat::make('kpi-tickets')->label('Open tickets')->value(18)->trend(0)->description('Answered within a day.'),
    ),

    // The value on the label's row, or the sparkline beside the text.
    Stats::make('kpis-week')->label('This week')->columns(3)->add(
        Stat::make('kpi-visitors')->label('Visitors')->value(8420, inline: true)
            ->trend(4.2, 'vs last week')->sparkline([980, 1150, 1210, 1090, 1302, 1340, 1348]),
        Stat::make('kpi-signups')->label('Sign-ups')->value(126)->trend(9, 'vs last week', '')
            ->sparkline([14, 18, 16, 21, 19, 22, 16], bar: true, inline: true)->color('success'),
        Stat::make('kpi-response')->label('First response')->value('1.8 h', inline: true)->goodWhen('down')
            ->trend(-12, 'vs last week')->description('Median, on working days.'),
    ),

    // An icon in a square beside the text, at its start or its end.
    Stats::make('kpis-team')->label('Team')->columns(3)->add(
        Stat::make('kpi-members')->label('Members')->value(48)->trend(6, 'this quarter', '')
            ->icon('people', position: 'start'),
        Stat::make('kpi-projects')->label('Active projects')->value(12)->trend(0)->color('info')
            ->icon('kanban', position: 'end'),
        Stat::make('kpi-incidents')->label('Incidents')->value(3)->goodWhen('down')->trend(-2, 'vs last week', '')
            ->color('danger')->icon('exclamation-triangle', position: 'start')->sparkline([7, 5, 6, 4, 5, 3]),
    ),

    TileLayout::make('widgets')->columns(3)
        ->tile('sales', 'Sales by month', Chart::make('sales-chart')->type('line')->title('Sales by month', false)
            ->labels(['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'])
            ->dataset('Sales', [120, 190, 150, 210, 240, 230]), cols: 2, rows: 2)
        ->tile('visits', 'Visits', Stat::make('tile-visits')->label('Visits today')->value(1204)
            // The stat says what it is: no header, its title for screen readers.
            ->trend(8, 'vs yesterday')->sparkline([900, 1010, 980, 1100, 1204]), titleVisible: false)
        ->tile('orders', 'Latest orders', Grid::make('orders-grid')->caption('Three most recent orders')
            ->column('id', 'Order')->column('total', 'Total')
            ->rows([
                ['id' => 'A-1', 'total' => '$40'],
                ['id' => 'A-2', 'total' => '$95'],
                ['id' => 'A-3', 'total' => '$12'],
            ]))
        ->reorderable()->resizable(),
];
