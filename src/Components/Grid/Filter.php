<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components\Grid;

use InvalidArgumentException;

/**
 * A column filter of a Grid, shown in the filter bar above the table:
 *
 * - text(): rows whose value contains the text, ignoring case;
 * - select($options): rows whose value is the chosen option;
 * - boolean(): yes or no, for true/false or 1/0 values;
 * - dateRange(): rows whose date (Y-m-d, or a date and time) is in the range, both days included.
 */
final class Filter
{
    public const TEXT = 'text';
    public const SELECT = 'select';
    public const BOOLEAN = 'boolean';
    public const DATE_RANGE = 'dateRange';

    /**
     * @param array<string, string> $options
     */
    private function __construct(private readonly string $type, private readonly array $options = [])
    {
    }

    /**
     * A text field: rows whose value contains it, ignoring case, pass.
     */
    public static function text(): self
    {
        return new self(self::TEXT);
    }

    /**
     * A drop-down list of values: rows whose value is the one chosen.
     *
     * @param array<int|string, string> $options Value => label.
     */
    public static function select(array $options): self
    {
        if ($options === []) {
            throw new InvalidArgumentException('A select filter needs at least one option.');
        }

        $normalized = [];
        foreach ($options as $value => $label) {
            $normalized[(string) $value] = (string) $label;
        }

        return new self(self::SELECT, $normalized);
    }

    /**
     * Any, Yes or No: rows whose value is true or false pass.
     */
    public static function boolean(): self
    {
        return new self(self::BOOLEAN);
    }

    /**
     * From and To dates: rows whose day is between them, both included, pass. Either may be
     * empty.
     */
    public static function dateRange(): self
    {
        return new self(self::DATE_RANGE);
    }

    /**
     * The filter's type: text, select, boolean or dateRange.
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * The select's options: value => label.
     *
     * @return array<string, string>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * The filter's options for the grid's script.
     *
     * @return array{type: string, options?: list<array{value: string, label: string}>}
     */
    public function toArray(): array
    {
        if ($this->options === []) {
            return ['type' => $this->type];
        }

        $options = [];
        foreach ($this->options as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return ['type' => $this->type, 'options' => $options];
    }
}
