<?php

declare(strict_types=1);

namespace Caelrik\Ui\Data;

/**
 * A checked new person of an org chart (OrgChart::newPerson()): their name, their job title (null
 * for none) and the id of their manager (null: at the top). Give them an id, save them, then
 * answer with the chart rendered again, or redirect back to its page.
 */
final class NewPerson
{
    /**
     * A new person, as OrgChart::newPerson() makes it once checked.
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $title,
        public readonly ?string $parent,
    ) {
    }
}
