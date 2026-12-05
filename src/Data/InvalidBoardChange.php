<?php

declare(strict_types=1);

namespace Caelrik\Ui\Data;

use RuntimeException;

/**
 * A new card or column a task board refuses (TaskBoard::newCard(), TaskBoard::newColumn(), or
 * your own rules): answer the board's script with a 422 and toArray(); its form stays open and
 * says why.
 */
final class InvalidBoardChange extends RuntimeException
{
    /**
     * @return array{message: string}
     */
    public function toArray(): array
    {
        return ['message' => $this->getMessage()];
    }
}
