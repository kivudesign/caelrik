<?php

declare(strict_types=1);

namespace Caelrik\Ui\Data;

/**
 * A source of rows for data-bound components (Grid today, Scheduler and others later).
 *
 * Field names in the request are already validated against FIELD_PATTERN and the
 * component's whitelist, so implementations may use them as column names.
 */
interface DataSourceInterface
{
    /**
     * The rows of the page asked for, searched, filtered and sorted, with the counts. Implement
     * it for your own storage; ArrayDataSource, and the Eloquent and Doctrine sources, do.
     *
     * @param DataRequest $request What the component asked for: page, size, sort, search, filters.
     */
    public function fetch(DataRequest $request): DataResult;
}
