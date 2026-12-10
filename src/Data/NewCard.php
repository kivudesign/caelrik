<?php

declare(strict_types=1);

namespace Caelrik\Ui\Data;

/**
 * A checked new card of a task board (TaskBoard::newCard()): its title, the key of its column,
 * and its description (null for none). Give it an id, save it last in its column, then answer
 * with the board rendered again, or redirect back to its page.
 */
final class NewCard
{
    /**
     * A new card, as TaskBoard::newCard() makes it once checked.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $column,
        public readonly ?string $description,
    ) {
    }
}
