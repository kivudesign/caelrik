<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Support;

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Components\Diagram;
use Caelrik\Ui\Components\Gantt;
use Caelrik\Ui\Components\Gauge;
use Caelrik\Ui\Components\ListView;
use Caelrik\Ui\Components\Map;
use Caelrik\Ui\Components\Progress;
use Caelrik\Ui\Components\Sparkline;
use Caelrik\Ui\Components\Stat;
use Caelrik\Ui\Components\Timeline;
use Caelrik\Ui\Support\Color;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ColorTest extends TestCase
{
    /**
     * Each component's color option, given a color.
     *
     * @return iterable<string, array{callable(string): mixed}>
     */
    public static function colorOptions(): iterable
    {
        yield 'Action' => [static fn (string $c) => Action::link('a', 'A', '/')->variant($c)];
        yield 'Card' => [static fn (string $c) => Card::make('c')->header($c)->border($c)];
        yield 'Diagram' => [static fn (string $c) => Diagram::make('d')->node('a', 'A', color: $c)];
        yield 'Gantt' => [static fn (string $c) => Gantt::make('g')->task('a', 'A', '2026-01-01', '2026-01-02', color: $c)];
        yield 'Gauge' => [static fn (string $c) => Gauge::make('g')->color($c)->band(0, 50, $c)];
        yield 'ListView' => [static fn (string $c) => ListView::make('l')->icon('star', color: $c)];
        yield 'Map' => [static fn (string $c) => Map::make('m')->marker(0.0, 0.0, 'A', color: $c)];
        yield 'Progress' => [static fn (string $c) => Progress::make()->color($c)];
        yield 'Sparkline' => [static fn (string $c) => Sparkline::make('s')->color($c)];
        yield 'Stat' => [static fn (string $c) => Stat::make('s')->color($c)];
        yield 'Timeline' => [static fn (string $c) => Timeline::make('t')->event('A', color: $c)];
    }

    #[DataProvider('colorOptions')]
    public function testEveryColorOptionTakesTheSameColorsDarkIncluded(callable $withColor): void
    {
        foreach (Color::NAMES as $color) {
            self::assertIsObject($withColor($color));
        }
        self::assertContains('dark', Color::NAMES);
    }

    #[DataProvider('colorOptions')]
    public function testLightIsRefusedItWouldVanishOnTheLightPage(callable $withColor): void
    {
        $this->expectException(InvalidArgumentException::class);
        $withColor('light');
    }
}
