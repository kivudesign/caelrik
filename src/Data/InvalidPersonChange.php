<?php

declare(strict_types=1);

namespace Caelrik\Ui\Data;

use RuntimeException;

/**
 * A change of an org chart it refuses (OrgChart::personChange(), OrgChart::newPerson(), or your
 * own rules): answer it with a 422 and toArray(); the form stays open and the message is read.
 */
final class InvalidPersonChange extends RuntimeException
{
    /**
     * The answer to send as JSON, with a 422: {"message": "..."}, shown to the user.
     *
     * @return array{message: string}
     */
    public function toArray(): array
    {
        return ['message' => $this->getMessage()];
    }
}
