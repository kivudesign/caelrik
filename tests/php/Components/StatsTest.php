<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Components;

use Caelrik\Ui\Components\Stat;
use Caelrik\Ui\Components\Stats;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StatsTest extends TestCase
{
    public function testAStatShowsItsLabelValueAndTrendInWords(): void
    {
        $html = Stat::make('revenue')->label('Revenue <net>')->value('$12,400')
            ->trend(12.5, 'vs last month')->description('Paid invoices.')->render();

        self::assertStringStartsWith(
            '<div id="revenue" class="caelrik-stat card caelrik-stat-primary" data-caelrik="stat"',
            $html,
        );
        self::assertStringContainsString(
            '<p class="caelrik-stat-label">Revenue &lt;net&gt;</p><p class="caelrik-stat-value">$12,400</p>'
            . '<p class="caelrik-stat-trend caelrik-stat-trend-good"><span aria-hidden="true" class="caelrik-stat-arrow">'
            . '▲</span> <span class="caelrik-stat-change">Up 12.5%</span> '
            . '<span class="caelrik-stat-period">vs last month</span></p>'
            . '<p class="caelrik-stat-description">Paid invoices.</p>',
            $html,
        );
        self::assertStringNotContainsString('<svg', $html);
        self::assertStringNotContainsString('style=', $html);
    }

    public function testTheTrendsMoodFollowsWhichWayIsGood(): void
    {
        $down = Stat::make('churn')->label('Churn')->value('2%')->trend(-0.5, '', ' pts');
        self::assertStringContainsString('caelrik-stat-trend-bad', $down->render());
        self::assertStringContainsString('>Down 0.5 pts</span>', $down->render());
        self::assertStringContainsString('caelrik-stat-trend-good', $down->goodWhen('down')->render());

        $flat = Stat::make('f')->label('F')->value(0)->trend(0)->labels(['flat' => 'Stable'])->render();
        self::assertStringContainsString('caelrik-stat-trend-flat', $flat);
        self::assertStringContainsString('>Stable</span>', $flat);
    }

    public function testNumbersAreFormatted(): void
    {
        self::assertStringContainsString('>1,204</p>', Stat::make('a')->label('A')->value(1204)->render());
        self::assertStringContainsString('>1,204.5</p>', Stat::make('a')->label('A')->value(1204.50)->render());
        self::assertStringContainsString('>Up 1,000%</span>', Stat::make('a')->label('A')->trend(1000)->render());
    }

    public function testTheSparklineIsANamedSparklineDrawnByECharts(): void
    {
        $html = Stat::make('visits')->label('Visits')->value('900')->sparkline([10, 20, 15])->color('warning')->render();

        self::assertStringContainsString('caelrik-stat-warning', $html);
        self::assertStringContainsString(
            '<span id="visits-sparkline" class="caelrik-sparkline caelrik-sparkline-md caelrik-sparkline-warning '
            . 'caelrik-stat-sparkline" data-caelrik="sparkline"',
            $html,
        );
        self::assertStringContainsString(
            'role="img" aria-label="Visits, last 3 values: from 10 to 15, lowest 10, highest 20."',
            $html,
        );
        self::assertStringContainsString('&quot;values&quot;:[10.0,20.0,15.0],&quot;type&quot;:&quot;area&quot;', $html);
        self::assertStringNotContainsString('<svg', $html);

        // Bars, for values counted per period; the same name.
        $bars = Stat::make('orders')->label('Orders')->sparkline([3, 5, 4], bar: true)->render();
        self::assertStringContainsString('&quot;type&quot;:&quot;bar&quot;', $bars);
        self::assertStringContainsString('aria-label="Orders, last 3 values: from 3 to 4, lowest 3, highest 5."', $bars);

        // Its name is translated with the stat's labels.
        self::assertStringContainsString(
            'aria-label="Visites : 2 valeurs"',
            Stat::make('f')->label('Visites')->sparkline([5, 5])->labels(['sparkline' => '{label} : {count} valeurs'])->render(),
        );
    }

    public function testTheValueCanBeOnTheLabelsRowWithItsTrendUnderIt(): void
    {
        $html = Stat::make('r')->label('Revenue')->value(1200, inline: true)->trend(5)
            ->description('Paid.')->sparkline([1, 2])->render();

        self::assertStringContainsString('class="caelrik-stat card caelrik-stat-primary caelrik-stat-inline"', $html);
        self::assertStringContainsString(
            '<div class="card-body"><div class="caelrik-stat-head"><p class="caelrik-stat-label">Revenue</p>'
            . '<div class="caelrik-stat-figure"><p class="caelrik-stat-value">1,200</p>'
            . '<p class="caelrik-stat-trend caelrik-stat-trend-good">',
            $html,
        );
        self::assertMatchesRegularExpression(
            '~</p></div></div><p class="caelrik-stat-description">Paid\.</p><span id="r-sparkline"~',
            $html,
        );
    }

    public function testAnInlineSparklineIsBesideTheTextInOneBlock(): void
    {
        $html = Stat::make('r')->label('Revenue')->value(1200, inline: true)->trend(5)
            ->sparkline([1, 2], inline: true)->render();

        self::assertStringContainsString('caelrik-stat-side', $html);
        self::assertStringNotContainsString('caelrik-stat-inline', $html, 'The text stays one block.');
        self::assertStringNotContainsString('caelrik-stat-head', $html);
        self::assertStringContainsString(
            '<div class="card-body"><div class="caelrik-stat-text"><p class="caelrik-stat-label">Revenue</p>'
            . '<p class="caelrik-stat-value">1,200</p>',
            $html,
        );
        self::assertMatchesRegularExpression('~</p></div><span id="r-sparkline" class="caelrik-sparkline~', $html);

        // Without values, there is nothing beside the text: the stacked tile.
        $plain = Stat::make('p')->label('P')->value(1)->render();
        self::assertStringNotContainsString('caelrik-stat-side', $plain);
        self::assertStringContainsString('<div class="card-body"><p class="caelrik-stat-label">', $plain);
    }

    public function testAnIconCanBeASquareAtTheStartOrTheEndOfTheText(): void
    {
        $start = Stat::make('s')->label('People')->value(250)->icon('people', position: 'start')->render();
        self::assertStringContainsString('caelrik-stat-icon-start', $start);
        // The label on top, as without a square; the square beside the value and trend.
        self::assertMatchesRegularExpression(
            '~<div class="card-body"><p class="caelrik-stat-label">People</p><div class="caelrik-stat-main">'
            . '<span class="caelrik-stat-icon"><span class="caelrik-stat-icon-box"><svg[^>]*aria-hidden="true".*'
            . '</span></span><div class="caelrik-stat-text"><p class="caelrik-stat-value">250</p>~',
            $start,
        );

        $end = Stat::make('e')->label('People')->value(250)->icon('people', position: 'end')->sparkline([1, 2])->render();
        self::assertMatchesRegularExpression('~<div class="caelrik-stat-text">.*</div><span class="caelrik-stat-icon">~', $end);
        // The sparkline under both, the tile's width.
        self::assertMatchesRegularExpression('~</span></span></div><span[^>]*caelrik-stat-sparkline~', $end);

        // By default, before the label, as before.
        $label = Stat::make('l')->label('People')->value(250)->icon('people')->render();
        self::assertStringNotContainsString('caelrik-stat-icon-box', $label);
        self::assertMatchesRegularExpression('~<p class="caelrik-stat-label"><svg~', $label);
    }

    public function testAnIconAtTheEndCannotShareItWithAnInlineSparkline(): void
    {
        $side = Stat::make('s')->label('People')->value(250)->sparkline([1, 2], inline: true);
        // The label on top; under it the square, the value, and the sparkline.
        self::assertMatchesRegularExpression(
            '~<p class="caelrik-stat-label">People</p><div class="caelrik-stat-main"><span class="caelrik-stat-icon">'
            . '.*<div class="caelrik-stat-text"><p class="caelrik-stat-value">250</p></div><span[^>]*caelrik-stat-sparkline~',
            (clone $side)->icon('people', position: 'start')->render(),
        );

        $this->expectException(LogicException::class);
        $side->icon('people', position: 'end')->render();
    }

    public function testTheLinkCoversTheTileAndMustBeSafe(): void
    {
        self::assertStringContainsString(
            '<p class="caelrik-stat-label"><a href="/reports" class="stretched-link">Sales</a></p>',
            Stat::make('s')->label('Sales')->link('/reports')->render(),
        );
        self::assertStringNotContainsString('<a', Stat::make('s')->label('Sales')->link('javascript:alert(1)')->render());
    }

    public function testStatsAreANamedList(): void
    {
        $html = Stats::make('kpis')->label('This month')->columns(3)
            ->add(Stat::make('a')->label('A'), Stat::make('b')->label('B'))
            ->render();

        self::assertStringStartsWith(
            '<ul id="kpis" class="caelrik-stats caelrik-stats-cols-3" data-caelrik="stats" data-caelrik-options="{}" '
            . 'aria-label="This month"><li><div id="a" class="caelrik-stat card',
            $html,
        );
        self::assertSame(2, substr_count($html, '<li>'));
    }

    public function testAVisibleHeadingNamesTheList(): void
    {
        $html = Stats::make('kpis')->label('Hidden')->heading('This <month>', 3)
            ->add(Stat::make('a')->label('A'))
            ->render();

        self::assertStringStartsWith(
            '<h3 id="kpis-heading" class="caelrik-stats-heading">This &lt;month&gt;</h3>'
            . '<ul id="kpis" class="caelrik-stats caelrik-stats-cols-4" data-caelrik="stats" data-caelrik-options="{}" '
            . 'aria-labelledby="kpis-heading"><li>',
            $html,
        );
        self::assertStringNotContainsString('aria-label=', $html);
    }

    public function testAStatNeedsALabelAndStatsNeedAStat(): void
    {
        $this->expectException(LogicException::class);
        Stat::make('a')->value(1)->render();
    }

    public function testEmptyStatsAreRefused(): void
    {
        $this->expectException(LogicException::class);
        Stats::make('k')->render();
    }

    /**
     * @return iterable<string, array{callable(): mixed}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'one value' => [static fn () => Stat::make('a')->sparkline([1])];
        yield 'not numbers' => [static fn () => Stat::make('a')->sparkline([1, '2'])];
        yield 'bad color' => [static fn () => Stat::make('a')->color('pink')];
        yield 'bad direction' => [static fn () => Stat::make('a')->goodWhen('sideways')];
        yield 'unknown label' => [static fn () => Stat::make('a')->labels(['nope' => 'x'])];
        yield 'no columns' => [static fn () => Stats::make('k')->columns(0)];
        yield 'seven columns' => [static fn () => Stats::make('k')->columns(7)];
        yield 'heading level 1' => [static fn () => Stats::make('k')->heading('K', 1)];
        yield 'icon position' => [static fn () => Stat::make('a')->icon('people', position: 'top')];
    }

    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationsAreRefused(callable $configure): void
    {
        $this->expectException(InvalidArgumentException::class);
        $configure();
    }
}
