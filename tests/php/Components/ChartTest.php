<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Components;

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Chart;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ChartTest extends TestCase
{
    public function testAChartWithAnEndpointSendsWhatItSaysWhenItFails(): void
    {
        self::assertSame(Chart::TEXTS, Chart::make()->url('/sales')->toArray()['texts']);
        self::assertArrayNotHasKey('texts', Chart::make()->labels(['A'])->dataset('S', [1])->toArray());

        $texts = Chart::make()->url('/sales')->texts(['loadFailed' => 'Pas de ventes.'])->toArray()['texts'];
        self::assertSame(['loadFailed' => 'Pas de ventes.', 'retry' => 'Try again'], $texts);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown chart text "failed": use loadFailed, retry.');
        Chart::make()->texts(['failed' => 'x']);
    }

    public function testRendersASurfaceWithAccessibleNameAndDataTable(): void
    {
        $html = Chart::make('sales')
            ->type('bar')
            ->title('Sales <2026>')
            ->labels(['Jan', 'Feb'])
            ->dataset('Revenue', [10, 20.5])
            ->render();

        self::assertStringContainsString('<figure id="sales"', $html);
        self::assertStringContainsString(
            '<div class="caelrik-chart__canvas"><div class="caelrik-chart__surface" role="img"'
            . ' aria-label="Sales &lt;2026&gt;"></div></div>',
            $html,
        );
        self::assertStringContainsString('<div class="visually-hidden caelrik-chart__data"><table><caption>Sales &lt;2026&gt;</caption>', $html);
        self::assertStringContainsString('<th scope="row">Feb</th><td>20.5</td>', $html);
    }

    public function testTheDataTableCornerIsNoHeaderAndPointsHaveARowEach(): void
    {
        $bars = Chart::make('b')->type('bar')->title('T')->labels(['Jan'])->dataset('Sales', [3])->render();
        self::assertStringContainsString('<thead><tr><td></td><th scope="col">Sales</th></tr></thead>', $bars);
        self::assertStringNotContainsString('<th scope="col"></th>', $bars);

        // A scatter chart: a row per point, named by its label, with x and y.
        $scatter = Chart::make('s')->type('scatter')->title('T')->labels(['P1', 'P2'])
            ->dataset('Points', [[1, 2], ['x' => 3, 'y' => 4]])->render();
        self::assertStringContainsString(
            '<thead><tr><td></td><th scope="col">x</th><th scope="col">y</th></tr></thead>'
            . '<tbody><tr><th scope="row">P1</th><td>1</td><td>2</td></tr>'
            . '<tr><th scope="row">P2</th><td>3</td><td>4</td></tr></tbody>',
            $scatter,
        );

        // Bubbles of two datasets, without labels: numbered, with the dataset's name, and r.
        $bubbles = Chart::make('u')->type('bubble')->title('T')
            ->dataset('North', [[1, 2, 10]])->dataset('South', [['x' => 3, 'y' => 4, 'r' => 20]])->render();
        self::assertStringContainsString('<th scope="col">r</th>', $bubbles);
        self::assertStringContainsString('<tr><th scope="row">North: 1</th><td>1</td><td>2</td><td>10</td></tr>', $bubbles);
        self::assertStringContainsString('<tr><th scope="row">South: 1</th><td>3</td><td>4</td><td>20</td></tr>', $bubbles);
    }

    public function testEChartsLabelOptionGoesUnderSeriesNotOverTheDatasetName(): void
    {
        $data = Chart::make()->labels(['Jan'])
            ->dataset('Sales', [3], ['label' => ['show' => true, 'position' => 'top'], 'stack' => 'total', 'data' => [9]])
            ->toData();

        self::assertSame(
            [['label' => 'Sales', 'data' => [3], 'stack' => 'total', 'series' => ['label' => ['show' => true, 'position' => 'top']]]],
            $data['datasets'],
        );
    }

    public function testPeriodsAreLinksAboveTheChartWithTheChosenOneMarked(): void
    {
        $chart = Chart::make('sales')->title('Sales')->labels(['Mon'])->dataset('Sales', [3])
            ->periods(['week' => 'This week', 'month' => 'This month'], default: 'month')
            ->actions(Action::link('report', 'Full report', '/report'));

        // The request asks for a period: its key; an unknown one or none: the default.
        self::assertSame('month', (clone $chart)->period(['period' => 'decade']));
        self::assertSame('month', (clone $chart)->period([]));
        self::assertSame('week', $chart->period(['period' => 'week', 'page' => '2']));

        $html = $chart->render();
        self::assertStringContainsString(
            '<div class="caelrik-chart__header"><p class="caelrik-chart__title">Sales</p><div class="caelrik-chart__tools">'
            . '<div class="btn-group caelrik-chart__periods" role="group" aria-label="Period">',
            $html,
        );
        // Each link keeps the request's other parameters; the chosen one is marked.
        self::assertStringContainsString(
            '<a href="?page=2&amp;period=week" class="btn btn-sm caelrik-action-button btn-secondary" aria-current="true" '
            . 'data-caelrik-period="week" data-caelrik-param="period">This week</a>',
            $html,
        );
        self::assertStringContainsString(
            '<a href="?page=2&amp;period=month" class="btn btn-sm caelrik-action-button btn-outline-secondary"',
            $html,
        );
        self::assertStringContainsString('href="/report"', $html);
        self::assertStringContainsString('data-caelrik-updated="Sales: This week"', $html);
        // The header writes the title: ECharts does not.
        self::assertArrayNotHasKey('title', $chart->toArray());
        self::assertArrayNotHasKey('period', $chart->toArray(), 'Without url(), the links open the page.');
        self::assertStringNotContainsString('data-caelrik-ajax', $html);
    }

    public function testWithAjaxThePeriodsUpdateTheChartAndWithUrlTheyLoadItsData(): void
    {
        $ajax = Chart::make('visits')->periods(['week' => 'Week', 'year' => 'Year'], name: 'visits')->ajax();
        self::assertStringContainsString('href="?visits=week"', $ajax->render());
        self::assertStringContainsString('data-caelrik-ajax="visits"', $ajax->render());

        $remote = Chart::make('sales')->url('/stats/sales')->periods(['week' => 'Week', 'year' => 'Year'])->ajax();
        $remote->period(['period' => 'year']);
        self::assertSame(['name' => 'period', 'current' => 'year', 'default' => 'week'], $remote->toArray()['period']);
        $html = $remote->render();
        self::assertStringNotContainsString('data-caelrik-ajax', $html, 'With url(), chart.js loads the data.');
        self::assertStringContainsString('role="status" data-caelrik-chart-status', $html);
    }

    public function testPeriodsCanBeADropdownWhoseButtonSaysThePeriodChosen(): void
    {
        $chart = Chart::make('visits')->title('Visits')->labels(['Mon'])->dataset('Visits', [3])
            ->periods(['week' => 'This week', 'year' => 'This year'], display: 'dropdown');
        $chart->period(['period' => 'year']);
        $html = $chart->render();

        self::assertStringContainsString(
            '<details class="caelrik-chart__period-menu"><summary class="btn btn-sm caelrik-action-button btn-outline-secondary">'
            . '<span class="visually-hidden">Period: </span><span data-caelrik-period-current>This year</span>',
            $html,
        );
        self::assertStringContainsString('<ul class="caelrik-chart__period-list list-unstyled" aria-label="Period">', $html);
        self::assertStringContainsString(
            '<li><a href="?period=year" class="caelrik-chart__period-item" aria-current="true"',
            $html,
        );
        self::assertStringNotContainsString('btn-group', $html);
    }

    public function testPeriodsRefuseWhatTheyCannotUse(): void
    {
        $cases = [
            static fn () => Chart::make()->periods([]),
            static fn () => Chart::make()->periods(['this week' => 'This week']),
            static fn () => Chart::make()->periods(['week' => 'Week'], default: 'year'),
            static fn () => Chart::make()->periods(['week' => 'Week'], name: '1st'),
            static fn () => Chart::make()->periods(['week' => 'Week'], display: 'select'),
        ];
        foreach ($cases as $case) {
            try {
                $case();
                self::fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        $this->expectException(LogicException::class);
        Chart::make()->period([]);
    }

    public function testBuildsDatasetsFromRows(): void
    {
        $chart = Chart::make()->fromRows(
            [['month' => 'Jan', 'orders' => '3', 'refunds' => 1], ['month' => 'Feb', 'orders' => 5, 'refunds' => null]],
            'month',
            ['orders' => 'Orders', 'refunds' => 'Refunds'],
        );

        self::assertSame([
            'labels' => ['Jan', 'Feb'],
            'datasets' => [
                ['label' => 'Orders', 'data' => [3, 5]],
                ['label' => 'Refunds', 'data' => [1, null]],
            ],
        ], $chart->toData());
    }

    public function testRemoteChartDoesNotEmbedData(): void
    {
        $options = Chart::make()->url('/stats')->height(300)->toArray();

        self::assertSame(['type' => 'line', 'url' => '/stats', 'texts' => Chart::TEXTS, 'height' => 300], $options);
    }

    public function testPatternsAreLeftToTheChartTypeUnlessSet(): void
    {
        self::assertArrayNotHasKey('patterns', Chart::make()->toArray());
        self::assertTrue(Chart::make()->type('bar')->patterns()->toArray()['patterns']);
        self::assertFalse(Chart::make()->patterns(false)->toArray()['patterns']);
    }

    public function testRawOptionsArePassedThrough(): void
    {
        $options = Chart::make()->options(['legend' => ['bottom' => 0], 'dataZoom' => [['type' => 'inside']]])->toArray();

        self::assertSame(0, $options['options']['legend']['bottom']);
        self::assertSame('inside', $options['options']['dataZoom'][0]['type']);
    }

    public function testRejectsUnknownType(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Chart::make()->type('pyramid');
    }

    public function testDatasetOptionsAreSeriesOptions(): void
    {
        $data = Chart::make()->labels(['Jan'])->dataset('Sales', [3], ['smooth' => true, 'stack' => 'total'])->toData();

        self::assertSame([['label' => 'Sales', 'data' => [3], 'smooth' => true, 'stack' => 'total']], $data['datasets']);
    }

    public function testATheme(): void
    {
        self::assertArrayNotHasKey('theme', Chart::make()->toArray());
        self::assertSame(['light' => 'vintage'], Chart::make()->theme('vintage')->toArray()['theme']);
        self::assertSame(
            ['light' => 'vintage', 'dark' => 'dark'],
            Chart::make()->theme('vintage', 'dark')->toArray()['theme'],
        );

        $brand = ['color' => ['#0b5', '#e60'], 'backgroundColor' => 'transparent'];
        self::assertSame(['light' => $brand, 'dark' => 'dark-bold'], Chart::make()->theme($brand, 'dark-bold')->toArray()['theme']);
    }

    public function testRejectsAThemeNameThatIsNotAName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid chart theme name "../x"');

        Chart::make()->theme('../x');
    }

    public function testRejectsAnEmptyThemeArray(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Chart::make()->theme('vintage', []);
    }

    public function testListsTheThemesEChartsShips(): void
    {
        $directory = dirname(__DIR__, 3) . '/node_modules/echarts/theme';
        if (!is_dir($directory)) {
            self::markTestSkipped('Run npm install to compare with the themes ECharts ships.');
        }
        $shipped = array_map(static fn (string $file): string => basename($file, '.js'), glob($directory . '/*.js') ?: []);
        sort($shipped);

        self::assertSame($shipped, Chart::themes());
    }

    public function testARenderer(): void
    {
        self::assertArrayNotHasKey('renderer', Chart::make()->toArray());
        self::assertSame('canvas', Chart::make()->renderer('canvas')->toArray()['renderer']);

        $this->expectException(InvalidArgumentException::class);
        Chart::make()->renderer('webgl');
    }

    public function testAGaugeThatRefreshesFromItsUrl(): void
    {
        $chart = Chart::make('cpu')->type('gauge')->title('CPU load')
            ->labels(['CPU'])->dataset('Load', [72], ['max' => 200, 'detail' => ['formatter' => '{value}%']])
            ->url('/stats/cpu')->refresh(5);
        $options = $chart->toArray();

        self::assertSame('gauge', $options['type']);
        self::assertSame('/stats/cpu', $options['url']);
        self::assertSame(5, $options['refresh']);
        // Its first value, and its dataset's options, which stay when new data arrives.
        self::assertSame([
            'labels' => ['CPU'],
            'datasets' => [['label' => 'Load', 'data' => [72], 'max' => 200, 'detail' => ['formatter' => '{value}%']]],
        ], $options['data']);
        // Its data table says the first value; the script writes it again after each load.
        self::assertStringContainsString('<th scope="row">CPU</th><td>72</td>', $chart->render());
    }

    public function testRefreshNeedsAUrlAndAtLeastASecond(): void
    {
        try {
            Chart::make('cpu')->type('gauge')->labels(['CPU'])->dataset('Load', [72])->refresh(5)->render();
            self::fail('Rendered a refresh without url().');
        } catch (LogicException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(InvalidArgumentException::class);
        Chart::make('cpu')->refresh(0);
    }
}
