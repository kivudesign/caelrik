<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use LogicException;

/**
 * A row of stat tiles: a list, named by its label or its visible heading, in 1 to 6 columns
 * (two on small screens, one on phones).
 *
 *     Stats::make('kpis')->heading('This month')->columns(4)->add($revenue, $orders, $visits, $churn);
 */
final class Stats extends Component
{
    private ?string $label = null;
    private ?string $heading = null;
    private int $headingLevel = 2;
    private int $columns = 4;

    /** @var list<Stat> */
    private array $stats = [];

    public static function name(): string
    {
        return 'stats';
    }

    /**
     * Names the list for screen readers only ("Key figures, list, 4 items"), when the page
     * already says what the stats are. heading() shows a name instead.
     *
     * @param string $label The list's name.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * A visible heading before the list, which names it: screen readers say "This month, list,
     * 4 items". It takes the place of label().
     *
     * @param string $heading The heading's text.
     * @param int $level Its level, 2 (the default) to 6: one below the heading above the row.
     * @throws InvalidArgumentException When $level is outside 2 to 6.
     */
    public function heading(string $heading, int $level = 2): self
    {
        if ($level < 2 || $level > 6) {
            throw new InvalidArgumentException('A heading level is 2 to 6.');
        }
        $this->heading = $heading;
        $this->headingLevel = $level;

        return $this;
    }

    /**
     * How many stats share a row on large screens; two on tablets, one on phones.
     *
     * @param int $columns 1 to 6; 4 by default.
     * @throws InvalidArgumentException When $columns is outside 1 to 6.
     */
    public function columns(int $columns): self
    {
        if ($columns < 1 || $columns > 6) {
            throw new InvalidArgumentException('A row of stats has 1 to 6 columns.');
        }
        $this->columns = $columns;

        return $this;
    }

    /**
     * Adds stats to the row, in order. Call it again to add more. render() throws a
     * LogicException when the row has none.
     *
     * @param Stat ...$stats The stats.
     */
    public function add(Stat ...$stats): self
    {
        foreach ($stats as $stat) {
            $this->stats[] = $stat;
        }

        return $this;
    }

    public function toArray(): array
    {
        return [];
    }

    public function render(): string
    {
        if ($this->stats === []) {
            throw new LogicException(sprintf('Stats "%s" has no stat.', $this->id));
        }
        $items = '';
        foreach ($this->stats as $stat) {
            $items .= Html::tag('li', [], $stat->render());
        }
        $attributes = $this->rootAttributes(['caelrik-stats', 'caelrik-stats-cols-' . $this->columns]);
        if ($this->heading === null) {
            $attributes['aria-label'] = $this->label;

            return Html::tag('ul', $attributes, $items);
        }
        $headingId = $this->id . '-heading';
        $attributes['aria-labelledby'] = $headingId;

        return Html::tag(
            'h' . $this->headingLevel,
            ['id' => $headingId, 'class' => 'caelrik-stats-heading'],
            Html::escape($this->heading),
        ) . Html::tag('ul', $attributes, $items);
    }
}
