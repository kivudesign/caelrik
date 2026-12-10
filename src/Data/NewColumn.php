<?php

declare(strict_types=1);

namespace Caelrik\Ui\Data;

/**
 * A checked new column of a task board (TaskBoard::newColumn()): its name, its most cards
 * (null for no limit), and a key made from its name that no column of the board has yet. Save
 * it after the other columns, then answer with the board rendered again, or redirect back to
 * its page.
 */
final class NewColumn
{
    /**
     * A new column, as TaskBoard::newColumn() makes it once checked.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly ?int $limit,
    ) {
    }
}
