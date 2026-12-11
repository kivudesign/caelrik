<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Color;
use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use LogicException;

/**
 * A sparkline: a small chart drawn by ECharts, the size of a word, for text, table cells and
 * record views; hovering it shows each value. It is an image named after its values' range
 * ("Revenue, last 7 values: from 8 to 16, lowest 8, highest 16."), or decorative() when the
 * values are written next to it. Caelrik.updateChart(id, [values]) gives it new values.
 *
 *     Sparkline::make()->label('Revenue')->values([8, 9, 12, 11, 14, 13, 16])->type('area')->markLast();
 */
final class Sparkline extends Component
{
    public const TYPES = ['line', 'area', 'bar'];
    public const SIZES = ['sm', 'md', 'lg'];
    public const COLORS = Color::NAMES;
    public const LABELS = [
        'name' => '{label}, last {count} values: from {first} to {last}, lowest {min}, highest {max}.',
    ];

    private string $label = '';
    private string $type = 'line';
    private string $size = 'md';
    private string $color = 'primary';
    private bool $markLast = false;
    private bool $decorative = false;

    /** @var list<float> */
    private array $values = [];

    /** @var array<string, string> */
    private array $labels = self::LABELS;

    public static function name(): string
    {
        return 'sparkline';
    }

    /**
     * What the values are ("Revenue"): the start of the sparkline's name, which screen readers
     * say ("Revenue, last 7 values: from 8 to 16, lowest 8, highest 16."). Required, unless
     * decorative(): render() throws a LogicException without either.
     *
     * @param string $label The name of the values.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The values, oldest first: one point or bar each.
     *
     * @param list<int|float> $values Two or more numbers (ints or floats: strings are refused).
     * @throws InvalidArgumentException With fewer than two values, or a value that is not a number.
     */
    public function values(array $values): self
    {
        $this->values = self::numbers($values);

        return $this;
    }

    /**
     * How the values are drawn.
     *
     * @param string $type line (the default), area (a line over a tinted area) or bar (bars from
     *     zero; negative values are outlined bars below the zero line).
     * @throws InvalidArgumentException When $type is unknown.
     */
    public function type(string $type): self
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf('Unknown sparkline type "%s".', $type));
        }
        $this->type = $type;

        return $this;
    }

    /**
     * The sparkline's size. It scales with the font size of the text around it.
     *
     * @param string $size sm, md (the default) or lg.
     * @throws InvalidArgumentException When $size is unknown.
     */
    public function size(string $size): self
    {
        if (!in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException(sprintf('Unknown sparkline size "%s".', $size));
        }
        $this->size = $size;

        return $this;
    }

    /**
     * The line's or the bars' color.
     *
     * @param string $color primary (the default), secondary, success, danger, warning, info or dark.
     * @throws InvalidArgumentException When $color is unknown.
     */
    public function color(string $color): self
    {
        if (!in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown sparkline color "%s".', $color));
        }
        $this->color = $color;

        return $this;
    }

    /**
     * A dot on the last value, on line and area sparklines: the latest figure stands out.
     *
     * @param bool $mark True to draw it, false not to (the default).
     */
    public function markLast(bool $mark = true): self
    {
        $this->markLast = $mark;

        return $this;
    }

    /**
     * Hides the sparkline from screen readers, when the values are written next to it (a
     * table with the numbers, a stat's value). It then needs no label().
     *
     * @param bool $decorative True to hide it, false (the default) for an image named by its values.
     */
    public function decorative(bool $decorative = true): self
    {
        $this->decorative = $decorative;

        return $this;
    }

    /**
     * Translates the sparkline's name.
     *
     * @param array<string, string> $labels Text by key. 'name': the name screen readers say, with
     *     {label}, {count}, {first}, {last}, {min} and {max} ("{label}, last {count} values: from
     *     {first} to {last}, lowest {min}, highest {max}." by default).
     * @throws InvalidArgumentException When a key is unknown.
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!array_key_exists($key, self::LABELS)) {
                throw new InvalidArgumentException(sprintf('Unknown sparkline label "%s".', $key));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'values' => $this->values,
            'type' => $this->type,
            'markLast' => $this->markLast ?: null,
            'label' => $this->decorative ? null : $this->label,
            'name' => $this->decorative ? null : $this->labels['name'],
        ], static fn (mixed $value): bool => $value !== null);
    }

    public function render(): string
    {
        if ($this->values === []) {
            throw new LogicException('A sparkline needs its values.');
        }
        if (!$this->decorative && trim($this->label) === '') {
            throw new LogicException('A sparkline needs a label, or decorative() next to its written values.');
        }

        return Html::tag('span', array_merge($this->rootAttributes([
            'caelrik-sparkline',
            'caelrik-sparkline-' . $this->size,
            'caelrik-sparkline-' . $this->color,
        ]), [
            'role' => $this->decorative ? null : 'img',
            'aria-label' => $this->decorative
                ? null
                : self::describe($this->labels['name'], $this->label, $this->values),
            'aria-hidden' => $this->decorative ? 'true' : null,
        ]), Html::tag('span', ['class' => 'caelrik-sparkline-chart', 'aria-hidden' => 'true'], ''));
    }

    /**
     * The name of a sparkline: the template with {label}, {count}, {first}, {last}, {min} and
     * {max} filled in, the numbers written with up to 2 decimals. Stat uses it for its own sparkline.
     *
     * @param string $template The name's template (see labels()).
     * @param string $label What the values are.
     * @param list<float> $values The values, oldest first.
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public static function describe(string $template, string $label, array $values): string
    {
        return strtr($template, [
            '{label}' => $label,
            '{count}' => (string) count($values),
            '{first}' => self::number($values[0]),
            '{last}' => self::number($values[count($values) - 1]),
            '{min}' => self::number(min($values)),
            '{max}' => self::number(max($values)),
        ]);
    }

    /**
     * Checks values for a sparkline and returns them as floats.
     *
     * @param array<mixed> $values The values to check.
     * @throws InvalidArgumentException With fewer than two values, or a value that is not a number.
     *
     * @return list<float>
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public static function numbers(array $values): array
    {
        if (count($values) < 2) {
            throw new InvalidArgumentException('A sparkline needs two values or more.');
        }
        foreach ($values as $value) {
            if (!is_int($value) && !is_float($value)) {
                throw new InvalidArgumentException('A sparkline holds numbers.');
            }
        }

        return array_map('floatval', array_values($values));
    }

    private static function number(float $value): string
    {
        $text = number_format($value, 2, '.', ',');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
