<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Color;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use Caelrik\Ui\Support\RawHtml;
use Caelrik\Ui\Support\Url;
use InvalidArgumentException;
use LogicException;
use Stringable;

/**
 * A stat tile: a label, a value, a trend against a previous period and a sparkline.
 *
 * The trend's direction is said in words ("Up", "Down"), not only by its arrow and color; the
 * sparkline is a Sparkline (an area, or bars, drawn by ECharts, each value on hover) whose name gives its
 * values' range; Caelrik.updateChart('{id}-sparkline', [values]) gives it new values. Put several
 * in Stats.
 *
 *     Stat::make('revenue')->label('Revenue')->value('$12,400')
 *         ->trend(12.5, 'vs last month')->sparkline([8, 9, 12, 11, 14, 13, 16]);
 *
 * Its parts are stacked by default. value($value, inline: true) puts the value on the label's
 * row, its trend under it; sparkline($values, inline: true) puts the sparkline beside the
 * label, value and trend, stacked.
 */
final class Stat extends Component
{
    public const LABELS = [
        'up' => 'Up',
        'down' => 'Down',
        'flat' => 'No change',
        'sparkline' => '{label}, last {count} values: from {first} to {last}, lowest {min}, highest {max}.',
    ];

    private const COLORS = Color::NAMES;

    private string $label = '';
    private string $value = '';
    private bool $valueInline = false;
    private ?string $description = null;
    private ?float $change = null;
    private string $changeText = '';
    private string $changeSuffix = '%';
    private string $good = 'up';
    private ?string $link = null;
    private string $color = 'primary';
    private Icon|RawHtml|null $icon = null;

    /** @var list<float> */
    private array $sparkline = [];
    private bool $sparklineBar = false;
    private bool $sparklineInline = false;

    /** @var array<string, string> */
    private array $labels = self::LABELS;

    public static function name(): string
    {
        return 'stat';
    }

    /**
     * What the figure is ("Revenue"), written above it. Required: render() throws a
     * LogicException without it.
     *
     * @param string $label The figure's name.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The figure, as shown.
     *
     * @param string|int|float $value A string is shown as it is ("$12,400", "4 min"); a number is
     *     written with thousands separators and up to 2 decimals (1204.5 shows "1,204.5").
     * @param bool $inline False (the default): the value under the label. True: at the end of the
     *     label's row, with the trend under it; it wraps under the label on a narrow tile.
     */
    public function value(string|int|float $value, bool $inline = false): self
    {
        $this->value = is_string($value) ? $value : self::number($value);
        $this->valueInline = $inline;

        return $this;
    }

    /**
     * A short text under the figure: what it counts, or where it comes from ("Paid invoices
     * only.").
     *
     * @param string $description The text.
     */
    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * The change against a previous period, said in words: "▲ Up 12.5% vs last month". The
     * color (green when good, red when bad, see goodWhen()) only repeats what the words say.
     *
     * @param float $change The change: 12.5 for +12.5%, -3 for a fall, 0 for no change.
     * @param string $text What it compares with ("vs last month"); empty by default.
     * @param string $suffix The change's unit: '%' by default, '' for a count, ' pts' for points.
     */
    public function trend(float $change, string $text = '', string $suffix = '%'): self
    {
        $this->change = $change;
        $this->changeText = $text;
        $this->changeSuffix = $suffix;

        return $this;
    }

    /**
     * Which way of change is good, for the trend's color.
     *
     * @param string $direction 'up' (the default: green when it rises) or 'down' (costs, churn,
     *     waiting times: green when it falls).
     * @throws InvalidArgumentException When $direction is neither.
     */
    public function goodWhen(string $direction): self
    {
        if (!in_array($direction, ['up', 'down'], true)) {
            throw new InvalidArgumentException('A stat is good when it goes up or down.');
        }
        $this->good = $direction;

        return $this;
    }

    /**
     * The last values, drawn as a Sparkline the width of the tile. Its id is the stat's
     * followed by "-sparkline": Caelrik.updateChart('revenue-sparkline', [...]) gives it new values.
     *
     * @param list<int|float> $values Two or more numbers, oldest first.
     * @param bool $bar False (the default): an area, for a level that moves (revenue, a balance).
     *     True: bars, for values counted per period (orders a day).
     * @param bool $inline False (the default): under the text. True: beside the label, value and
     *     trend, which stay one stacked block (value()'s $inline then has no effect).
     * @throws InvalidArgumentException With fewer than two values, or a value that is not a number.
     */
    public function sparkline(array $values, bool $bar = false, bool $inline = false): self
    {
        $this->sparkline = Sparkline::numbers($values);
        $this->sparklineBar = $bar;
        $this->sparklineInline = $inline;

        return $this;
    }

    /**
     * The color of the sparkline and the icon.
     *
     * @param string $color primary (the default), secondary, success, danger, warning, info or dark.
     * @throws InvalidArgumentException When $color is unknown.
     */
    public function color(string $color): self
    {
        if (!in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown stat color "%s".', $color));
        }
        $this->color = $color;

        return $this;
    }

    /**
     * Makes the label a link, whose click area covers the whole tile.
     *
     * @param string|null $url A relative, http or https URL; any other (javascript:…) is left out,
     *     and null removes the link.
     */
    public function link(?string $url): self
    {
        $this->link = $url === null ? null : Url::safe($url);

        return $this;
    }

    /**
     * Translates the stat's texts.
     *
     * @param array<string, string> $labels Text by key: 'up' ("Up"), 'down' ("Down"), 'flat' ("No
     *     change"), said before the trend; 'sparkline', the sparkline's name, with {label}, {count},
     *     {first}, {last}, {min} and {max}.
     * @throws InvalidArgumentException When a key is unknown.
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!array_key_exists($key, self::LABELS)) {
                throw new InvalidArgumentException(sprintf('Unknown stat label "%s".', $key));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    public function toArray(): array
    {
        return [];
    }

    /**
     * An icon before the label, in the stat's color(). It is decorative.
     *
     * @param string|Stringable|null $icon A Bootstrap icon's name ('people'), an Icon, HTML you
     *     trust, or null for none.
     */
    public function icon(string|Stringable|null $icon): self
    {
        $this->icon = Icon::from($icon);

        return $this;
    }

    public function render(): string
    {
        if (trim($this->label) === '') {
            throw new LogicException(sprintf('Stat "%s" needs a label.', $this->id));
        }
        $label = Html::escape($this->label);
        if ($this->link !== null) {
            $label = Html::tag('a', ['href' => $this->link, 'class' => 'stretched-link'], $label);
        }
        $label = Html::tag('p', ['class' => 'caelrik-stat-label'], Icon::beside($this->icon, $label));
        $figure = Html::tag('p', ['class' => 'caelrik-stat-value'], Html::escape($this->value))
            . $this->renderTrend();
        $description = $this->description === null
            ? ''
            : Html::tag('p', ['class' => 'caelrik-stat-description'], Html::escape($this->description));
        $classes = ['caelrik-stat', 'card', 'caelrik-stat-' . $this->color];

        if ($this->sparklineInline && $this->sparkline !== []) {
            // The sparkline beside the text, which stays one stacked block.
            $classes[] = 'caelrik-stat-side';
            $body = Html::tag('div', ['class' => 'caelrik-stat-text'], $label . $figure . $description)
                . $this->renderSparkline();
        } elseif ($this->valueInline) {
            // The value on the label's row, its trend attached under it.
            $classes[] = 'caelrik-stat-inline';
            $body = Html::tag('div', ['class' => 'caelrik-stat-head'], $label
                . Html::tag('div', ['class' => 'caelrik-stat-figure'], $figure))
                . $description . $this->renderSparkline();
        } else {
            $body = $label . $figure . $description . $this->renderSparkline();
        }

        return Html::tag(
            'div',
            $this->rootAttributes($classes),
            Html::tag('div', ['class' => 'card-body'], $body),
        );
    }

    private function renderTrend(): string
    {
        if ($this->change === null) {
            return '';
        }
        $direction = $this->change > 0 ? 'up' : ($this->change < 0 ? 'down' : 'flat');
        $mood = $direction === 'flat' ? 'flat' : ($direction === $this->good ? 'good' : 'bad');
        $arrow = ['up' => '▲', 'down' => '▼', 'flat' => '→'][$direction];
        $amount = $direction === 'flat' ? '' : ' ' . self::number(abs($this->change)) . $this->changeSuffix;
        $change = $this->labels[$direction] . $amount;

        return Html::tag(
            'p',
            ['class' => 'caelrik-stat-trend caelrik-stat-trend-' . $mood],
            Html::tag('span', ['aria-hidden' => 'true', 'class' => 'caelrik-stat-arrow'], $arrow) . ' '
                . Html::tag('span', ['class' => 'caelrik-stat-change'], Html::escape($change))
                . ($this->changeText === ''
                    ? ''
                    : ' ' . Html::tag('span', ['class' => 'caelrik-stat-period'], Html::escape($this->changeText))),
        );
    }

    private function renderSparkline(): string
    {
        if ($this->sparkline === []) {
            return '';
        }

        return Sparkline::make($this->id . '-sparkline')
            ->label($this->label)
            ->values($this->sparkline)
            ->type($this->sparklineBar ? 'bar' : 'area')
            ->color($this->color)
            ->labels(['name' => $this->labels['sparkline']])
            ->addClass('caelrik-stat-sparkline')
            ->render();
    }

    private static function number(int|float $value): string
    {
        $text = number_format((float) $value, 2, '.', ',');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
