<?php

declare(strict_types=1);

namespace Caelrik\Ui\Data;

/**
 * A checked change of a person in an org chart (OrgChart::personChange()): their name, their job
 * title (null for none) and the id of their manager (null: at the top). A new manager moves them,
 * with the people under them. Save it, then answer with the chart rendered again, or redirect
 * back to its page.
 */
final class PersonChange
{
    /**
     * A person's change, as OrgChart::personChange() makes it once checked.
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $title,
        public readonly ?string $parent,
    ) {
    }
}
