<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Components\Grid\Column;
use Caelrik\Ui\Components\Grid\Editor;
use Caelrik\Ui\Components\Grid\Filter;
use Caelrik\Ui\Data\Aggregate;
use Caelrik\Ui\Data\CellEdit;
use Caelrik\Ui\Data\DataRequest;
use Caelrik\Ui\Data\DataResult;
use Caelrik\Ui\Data\DataSourceInterface;
use Caelrik\Ui\Data\InvalidCellEdit;
use Caelrik\Ui\Data\InvalidNewRow;
use Caelrik\Ui\Data\NewRow;
use Caelrik\Ui\Support\Arr;
use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use LogicException;

/**
 * Data grid backed by DataTables.
 *
 * Client-side mode: pass rows with rows(); they are rendered as HTML (readable without JS).
 * Server-side mode: pass an endpoint with url(); the endpoint answers with respond().
 * Columns with a filter() get a filter bar above the table, shown once JavaScript runs.
 * Actions (actions()) get a last column with a button for each row. A selectable grid
 * (selectable()) gets a first column of checkboxes, and bulk actions (bulkActions()) a bar
 * above the table that sends the selected rows. Columns with a total() get a footer, and a grid
 * grouped by a field (groupBy()) shows a heading row, counted and totalled, before each group.
 * Columns with an editor (Column::editable()) are changed in place and saved to inlineEdit()'s URL,
 * and addRows() lets the user add a row with the same editors, saved to its URL.
 */
final class Grid extends Component
{
    public const EXPORT_FORMATS = ['copy', 'csv', 'print'];

    /** The key of a row from respond() that holds its formatted cells' HTML, by field. */
    public const CELLS = '@cells';

    /** Texts of the filter bar, with their English defaults. */
    public const LABELS = [
        'filters' => 'Filters',
        'any' => 'Any',
        'yes' => 'Yes',
        'no' => 'No',
        'from' => 'From',
        'to' => 'To',
        'clear' => 'Clear filters',
        'actions' => 'Actions',
        'select' => 'Select',
        'selectAll' => 'Select all rows on this page',
        'selected' => '{count} selected',
        'noneSelected' => 'No rows selected',
        'bulkActions' => 'Selected rows',
        'columns' => 'Columns',
        'showColumns' => 'Show columns',
        'empty' => 'No rows to show',
        'noMatches' => 'No rows match your search or filters',
        'reset' => 'Clear filters and search',
        'loadFailed' => 'The rows could not be loaded.',
        'retry' => 'Try again',
        'sum' => 'Total',
        'avg' => 'Average',
        'count' => 'Count',
        'min' => 'Minimum',
        'max' => 'Maximum',
        'groupRow' => '{count} row',
        'groupRows' => '{count} rows',
        'noGroup' => 'None',
        'decimal' => '.',
        'thousands' => ',',
        'edit' => 'Edit {column} of {row}',
        'editField' => '{column} of {row}',
        'saved' => '{column} of {row} saved.',
        'editFailed' => 'The change was not saved. Try again.',
        'required' => 'Enter a value.',
        'invalid' => 'Enter a valid value.',
        'tooLong' => 'Use {max} characters at most.',
        'tooLow' => 'Enter {min} or more.',
        'tooHigh' => 'Enter {max} or less.',
        'add' => 'Add row',
        'newRow' => 'the new row',
        'saveRow' => 'Save',
        'cancelRow' => 'Cancel',
        'added' => 'Row added.',
        'addFailed' => 'The row was not added. Try again.',
        'search' => 'Search:',
        'perPage' => '{menu} entries per page',
        'all' => 'All',
        'info' => 'Showing {start} to {end} of {total} entries',
        'infoEmpty' => 'Showing 0 to 0 of 0 entries',
        'infoFiltered' => '(filtered from {max} total entries)',
        'loading' => 'Loading...',
        'first' => 'First',
        'previous' => 'Previous',
        'next' => 'Next',
        'last' => 'Last',
        'sortable' => ': Activate to sort',
        'sortableReverse' => ': Activate to invert sorting',
        'sortableRemove' => ': Activate to remove sorting',
        'copy' => 'Copy',
        'csv' => 'CSV',
        'print' => 'Print',
        'copyTitle' => 'Copy to clipboard',
        'copied' => 'Copied {count} rows to clipboard',
        'copiedOne' => 'Copied one row to clipboard',
    ];

    /**
     * DataTables' own texts: label => [where in DataTables' `language` option, whether it is
     * written as HTML]. Sent only when changed, so DataTables keeps its plurals ("1 entry").
     */
    private const LANGUAGE = [
        'search' => ['search', true],
        'perPage' => ['lengthMenu', true],
        'all' => ['lengthLabels.-1', false],
        'info' => ['info', true],
        'infoEmpty' => ['infoEmpty', true],
        'infoFiltered' => ['infoFiltered', true],
        'loading' => ['loadingRecords', true],
        'first' => ['aria.paginate.first', false],
        'previous' => ['aria.paginate.previous', false],
        'next' => ['aria.paginate.next', false],
        'last' => ['aria.paginate.last', false],
        'sortable' => ['aria.orderable', false],
        'sortableReverse' => ['aria.orderableReverse', false],
        'sortableRemove' => ['aria.orderableRemove', false],
        'copy' => ['buttons.copy', true],
        'csv' => ['buttons.csv', true],
        'print' => ['buttons.print', true],
        'copyTitle' => ['buttons.copyTitle', true],
        'copied' => ['buttons.copySuccess._', true],
        'copiedOne' => ['buttons.copySuccess.1', true],
        'decimal' => ['decimal', false],
        'thousands' => ['thousands', false],
    ];

    /** Caelrik's placeholders in DataTables' texts, and DataTables' own. */
    private const LANGUAGE_PLACEHOLDERS = [
        '{menu}' => '_MENU_',
        '{start}' => '_START_',
        '{end}' => '_END_',
        '{total}' => '_TOTAL_',
        '{max}' => '_MAX_',
        '{count}' => '%d',
    ];

    /** The labels the inline editor reads in the browser. */
    private const EDIT_LABELS = [
        'edit', 'editField', 'saved', 'editFailed', 'required', 'invalid',
        'tooLong', 'tooLow', 'tooHigh', 'yes', 'no',
    ];

    /** The labels the new row reads in the browser, besides the inline editor's. */
    private const ADD_LABELS = ['add', 'newRow', 'saveRow', 'cancelRow', 'added', 'addFailed'];

    /** An edit button's pencil (Bootstrap Icons, MIT), hidden from assistive technology. */
    private const PENCIL = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" '
        . 'viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5'
        . ' 0 0 1 0 .708l-10 10a.5.5 0 0 1-.168.11l-5 2a.5.5 0 0 1-.65-.65l2-5a.5.5 0 0 1 .11-.168zM11.207 2.5 13.5'
        . ' 4.793 14.793 3.5 12.5 1.207zm1.586 3L10.5 3.207 4 9.707V10h.5a.5.5 0 0 1 .5.5v.5h.5a.5.5 0 0 1 .5.5'
        . 'v.5h.293zm-9.761 5.175-.106.106-1.528 3.821 3.821-1.528.106-.106A.5.5 0 0 1 5 12.5V12h-.5a.5.5 0 0 1'
        . '-.5-.5V11h-.5a.5.5 0 0 1-.468-.325"/></svg>';

    /** How respond() reads each kind of column filter. */
    private const REQUEST_TYPES = [
        Filter::TEXT => DataRequest::FILTER_TEXT,
        Filter::SELECT => DataRequest::FILTER_EXACT,
        Filter::BOOLEAN => DataRequest::FILTER_BOOLEAN,
        Filter::DATE_RANGE => DataRequest::FILTER_DATE_RANGE,
    ];

    /** @var list<Column> */
    private array $columns = [];

    private ?string $url = null;

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    private int $pageSize = 10;

    /** @var list<int> */
    private array $pageSizes = [10, 25, 50, 100];

    private bool $searchable = true;

    /** @var array{field: string, direction: 'asc'|'desc'}|null */
    private ?array $defaultSort = null;

    /** @var list<string> */
    private array $export = [];

    private ?string $caption = null;

    private bool $captionHidden = false;

    /** @var array<string, string> */
    private array $labels = self::LABELS;

    /** @var list<Action> */
    private array $actions = [];

    private ?string $rowTitle = null;

    private ?string $selectKey = null;

    private string $selectName = 'ids';

    /** @var list<Action> */
    private array $bulkActions = [];

    private bool $columnToggle = false;

    private bool $rememberColumns = true;

    private ?string $emptyTitle = null;

    private ?string $emptyDescription = null;

    private ?Action $emptyAction = null;

    private ?string $groupBy = null;

    private ?string $editUrl = null;

    private string $editMethod = 'PATCH';

    private ?string $addUrl = null;

    private string $addMethod = 'POST';

    private ?string $csrfToken = null;

    private string $csrfField = '_token';

    private string $csrfHeader = 'X-CSRF-TOKEN';

    public static function name(): string
    {
        return 'grid';
    }

    /**
     * Adds a column, after the others. The function, when given, receives the Column to set it:
     * sortable(), searchable(), hidden(), filter(), total(), editable() and the others; what it
     * returns is ignored. A grid needs one column at least.
     *
     *     ->column('id', 'ID', static fn (Column $c) => $c->hidden())
     *     ->column('total', 'Total', static fn (Column $c) => $c->total()->className('text-end'))
     *
     * @param string $field The rows' field it shows: 'email', or 'customer.name' for a nested one.
     * @param string|null $title Its header; the field by default ('customer_name' reads "Customer
     *     name").
     * @param (callable(Column): mixed)|null $configure Sets the column's options; null for none.
     * @throws InvalidArgumentException When $field is not a valid field name.
     */
    public function column(string $field, ?string $title = null, ?callable $configure = null): self
    {
        $column = Column::make($field, $title);

        if ($configure !== null) {
            $configure($column);
        }

        $this->columns[] = $column;

        return $this;
    }

    /**
     * Adds columns made beforehand, after the others: Column::make('email', 'E-mail').
     *
     * @param Column ...$columns The columns.
     */
    public function addColumn(Column ...$columns): self
    {
        array_push($this->columns, ...$columns);

        return $this;
    }

    /**
     * The grid's columns, in order.
     *
     * @return list<Column>
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /**
     * Switches to server-side mode: paging, sorting and search are done by this endpoint.
     */
    public function url(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * The rows, for a client-side grid: arrays of field => value, nested for a dot field
     * ('customer.name'). The browser sorts, searches and pages them; without JavaScript, they are
     * all shown. Not with url().
     *
     * @param iterable<array<string, mixed>> $rows
     */
    public function rows(iterable $rows): self
    {
        $this->rows = [];

        foreach ($rows as $row) {
            $this->rows[] = $row;
        }

        return $this;
    }

    /**
     * The rows per page at first: 10 by default.
     *
     * @param int $pageSize 1 to 1000.
     * @throws InvalidArgumentException When $pageSize is outside 1 to 1000.
     */
    public function pageSize(int $pageSize): self
    {
        if ($pageSize < 1 || $pageSize > DataRequest::MAX_PER_PAGE) {
            throw new InvalidArgumentException(
                sprintf('Page size must be between 1 and %d.', DataRequest::MAX_PER_PAGE),
            );
        }

        $this->pageSize = $pageSize;

        return $this;
    }

    /**
     * The page sizes the user can choose from: [10, 25, 50, 100] by default.
     *
     * @param list<int> $pageSizes The sizes, in order.
     */
    public function pageSizes(array $pageSizes): self
    {
        $this->pageSizes = array_values(array_map('intval', $pageSizes));

        return $this;
    }

    /**
     * The order of the rows until the user sorts them: a sortable column, ascending or
     * descending. Without it, rows are sorted by the first column, ascending. A grid with
     * groupBy() is sorted by its group first, then by this column.
     *
     *     ->defaultSort('created_at', 'desc')
     *
     * @param 'asc'|'desc' $direction
     * @throws InvalidArgumentException When $field is not a valid field name, or $direction is
     *     neither 'asc' nor 'desc'.
     */
    public function defaultSort(string $field, string $direction = 'asc'): self
    {
        if (!DataRequest::isValidField($field)) {
            throw new InvalidArgumentException(sprintf('Invalid sort field "%s".', $field));
        }
        if ($direction !== 'asc' && $direction !== 'desc') {
            throw new InvalidArgumentException(sprintf(
                'Invalid sort direction "%s": use "asc" or "desc".',
                $direction,
            ));
        }
        $this->defaultSort = ['field' => $field, 'direction' => $direction];

        return $this;
    }

    /**
     * Shows the search box (the default), which searches the searchable columns.
     *
     * @param bool $searchable False to hide it.
     */
    public function searchable(bool $searchable = true): self
    {
        $this->searchable = $searchable;

        return $this;
    }

    /**
     * Export buttons above the table, for the rows shown.
     *
     * @param string ...$formats copy, csv and print, in the order given.
     * @throws InvalidArgumentException When a format is unknown.
     */
    public function export(string ...$formats): self
    {
        $unknown = array_diff($formats, self::EXPORT_FORMATS);

        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported export format(s): %s. Supported: %s.',
                implode(', ', $unknown),
                implode(', ', self::EXPORT_FORMATS),
            ));
        }

        $this->export = array_values(array_unique($formats));

        return $this;
    }

    /**
     * Table caption, used by screen readers to identify the table (WCAG 1.3.1).
     */
    public function caption(string $caption, bool $visuallyHidden = false): self
    {
        $this->caption = $caption;
        $this->captionHidden = $visuallyHidden;

        return $this;
    }

    /**
     * Buttons for each row, in a last column: Action::link() and Action::request(). The
     * fields their URLs and texts read (`{id}`) must be columns of the grid; hide the ones
     * not to show (Column::hidden()).
     */
    public function actions(Action ...$actions): self
    {
        array_push($this->actions, ...$actions);

        return $this;
    }

    /**
     * A first column of checkboxes to select rows, and a box that selects every row of the
     * page. `$key` identifies a row (a column, hidden or not); bulk actions send the selected
     * keys as `$name[]`. The selection is kept across pages, filters and sorting.
     */
    public function selectable(string $key = 'id', string $name = 'ids'): self
    {
        if (!DataRequest::isValidField($key)) {
            throw new InvalidArgumentException(sprintf('Invalid row key "%s".', $key));
        }
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid selection name "%s".', $name));
        }
        $this->selectKey = $key;
        $this->selectName = $name;

        return $this;
    }

    /**
     * Request actions for the selected rows, in a bar above the table ("3 selected"):
     * Action::request('delete', 'Delete', '/members/bulk-delete')->confirm('Delete {count} members?').
     * They post the selected keys (`ids[]`) to their URL. Needs selectable().
     */
    public function bulkActions(Action ...$actions): self
    {
        foreach ($actions as $action) {
            if (!$action->isRequest()) {
                throw new InvalidArgumentException(sprintf(
                    'Bulk action "%s" must be a request (Action::request()).',
                    $action->getName(),
                ));
            }
        }
        array_push($this->bulkActions, ...$actions);

        return $this;
    }

    /**
     * What the grid shows when it has no rows at all, e.g. 'No members yet', 'Invite your team
     * to get started.' and an Action::link() to the invitation page. When search or filters
     * match no row, the grid says so instead, with a button that clears them.
     */
    public function emptyState(string $title, ?string $description = null, ?Action $action = null): self
    {
        $this->emptyTitle = $title;
        $this->emptyDescription = $description;
        $this->emptyAction = $action;

        return $this;
    }

    /**
     * Where a change to an editable cell (Column::editable()) is saved, e.g. '/members/{id}':
     * `{field}` takes the row's value. The browser sends `field` and `value` in a form-encoded
     * POST, with `_method` set to `$method`, so that PHP reads them in $_POST. Read them with
     * cellEdit(), and answer with CellEdit::answer() or, for a refused value, a 422 with
     * InvalidCellEdit::toArray().
     */
    public function inlineEdit(string $url, string $method = 'PATCH'): self
    {
        $method = strtoupper($method);
        if (!in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            throw new InvalidArgumentException(sprintf(
                'Inline edits are sent with POST, PUT or PATCH, not %s.',
                $method,
            ));
        }
        $this->editUrl = $url;
        $this->editMethod = $method;

        return $this;
    }

    /**
     * Lets the user add rows: an Add row button above the table opens a new row at the top,
     * with the editors of the editable columns (Column::editable()), so inline editing must
     * be on (inlineEdit()). The browser checks the values, then sends them to `$url` in a
     * form-encoded POST: `values[field]` for each editable column, with `_method` set to
     * `$method` when it is not POST, and the CSRF token of csrf(). Read them with newRow(),
     * and answer with NewRow::answer() or, for refused values, a 422 with
     * InvalidNewRow::toArray().
     */
    public function addRows(string $url, string $method = 'POST'): self
    {
        $method = strtoupper($method);
        if (!in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            throw new InvalidArgumentException(sprintf(
                'New rows are sent with POST, PUT or PATCH, not %s.',
                $method,
            ));
        }
        $this->addUrl = $url;
        $this->addMethod = $method;

        return $this;
    }

    /**
     * Reads a new row the browser sent ($_POST): a value for each editable column, checked
     * by its editor. Fields of other columns, and unknown ones, are ignored.
     *
     * @param array<string, mixed> $input
     * @throws InvalidNewRow With a message for each refused field (answer it with a 422).
     */
    public function newRow(array $input): NewRow
    {
        $sent = is_array($input['values'] ?? null) ? $input['values'] : [];
        $values = [];
        $errors = [];
        foreach ($this->columns as $column) {
            $editor = $column->getEditor();
            if ($editor === null) {
                continue;
            }
            $field = $column->getField();
            try {
                $values[$field] = $editor->parse($field, $sent[$field] ?? null, $this->labels);
            } catch (InvalidCellEdit $refusal) {
                $errors[$field] = $refusal->getMessage();
            }
        }
        if ($errors !== []) {
            throw new InvalidNewRow($errors);
        }

        return new NewRow($values);
    }

    /**
     * The CSRF token sent with inline edits and new rows, as a form field and a header.
     */
    public function csrf(string $token, string $field = '_token', string $header = 'X-CSRF-TOKEN'): self
    {
        $this->csrfToken = $token;
        $this->csrfField = $field;
        $this->csrfHeader = $header;

        return $this;
    }

    /**
     * Reads an inline edit the browser sent ($_POST): only an editable column's field is
     * accepted, with a value its editor allows.
     *
     * @param array<string, mixed> $input
     * @throws InvalidCellEdit With a message for the user (answer it with a 422).
     */
    public function cellEdit(array $input): CellEdit
    {
        $field = is_string($input['field'] ?? null) ? $input['field'] : '';
        foreach ($this->columns as $column) {
            $editor = $column->getEditor();
            if ($editor !== null && $column->getField() === $field) {
                return new CellEdit($field, $editor->parse($field, $input['value'] ?? null, $this->labels));
            }
        }

        $field = $field === '' || !DataRequest::isValidField($field) ? 'value' : $field;

        throw new InvalidCellEdit($field, $this->labels['invalid']);
    }

    /**
     * Groups the rows by a field (a column, hidden or not): they are sorted by it first, and
     * each group starts with a heading row that names it, counts its rows and totals its
     * columns that have a total(). Counts and totals cover the whole group, not only the page.
     */
    public function groupBy(?string $field): self
    {
        if ($field !== null && !DataRequest::isValidField($field)) {
            throw new InvalidArgumentException(sprintf('Invalid group field "%s".', $field));
        }
        $this->groupBy = $field;

        return $this;
    }

    /**
     * A Columns button that lets the user show or hide columns, except those that are not
     * toggleable() and hidden() ones. With `$remember`, the choice is kept in the browser
     * (localStorage), per grid id.
     */
    public function columnToggle(bool $enabled = true, bool $remember = true): self
    {
        $this->columnToggle = $enabled;
        $this->rememberColumns = $remember;

        return $this;
    }

    /**
     * The field that names a row in its buttons' accessible names ("Delete Ada Lovelace"):
     * by default, the first visible column.
     */
    public function rowTitle(string $field): self
    {
        if (!DataRequest::isValidField($field)) {
            throw new InvalidArgumentException(sprintf('Invalid row title field "%s".', $field));
        }
        $this->rowTitle = $field;

        return $this;
    }

    /**
     * Translates the grid's texts, e.g. ['clear' => 'Effacer les filtres']: the filter bar, the
     * actions column, the editors, and DataTables' own texts (the search box, the page size menu,
     * "Showing 1 to 10 of 57 entries", the pager and the export buttons). Placeholders in
     * braces, such as {start}, {end} and {total}, are replaced by their values.
     *
     * @param array<string, string> $labels Keys from self::LABELS.
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!array_key_exists($key, self::LABELS)) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown grid label "%s". Available: %s.',
                    $key,
                    implode(', ', array_keys(self::LABELS)),
                ));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    /**
     * Answers a server-side request for this grid.
     *
     * Only declared columns may be sorted or searched, a column filter applies only as its
     * type says, and the returned rows contain only declared column fields, so nothing else
     * from the data source leaks out.
     *
     * @param array<string, mixed> $query Usually `$_GET` or `$request->query()`.
     */
    public function respond(DataSourceInterface $source, array $query): DataResult
    {
        $this->assertGroup();
        $this->assertDefaultSort();
        $sortable = $this->fields(static fn (Column $column): bool => $column->isSortable());
        $request = DataRequest::fromArray(
            $query,
            sortable: $this->groupBy === null ? $sortable : [...$sortable, $this->groupBy],
            searchable: $this->fields(static fn (Column $column): bool => $column->isSearchable()),
            defaultPerPage: $this->pageSize,
            filterTypes: $this->filterTypes(),
            totals: $this->totals(),
            groupBy: $this->groupBy,
            defaultSort: $this->defaultSort === null ? [] : [$this->defaultSort],
        );

        return $source->fetch($request)->map(fn (array $row): array => $this->rowData($row));
    }

    /**
     * A row as respond() sends it to the browser: the columns' fields only, and under
     * Grid::CELLS the HTML of the cells that Column::format() writes. Answer a new row of
     * addRows() with it, so that its formatted cells show at once: ['data' => $grid->rowData($saved)].
     *
     * @param array<string, mixed> $row The row, with every field the formats read.
     * @return array<string, mixed>
     */
    public function rowData(array $row): array
    {
        $projected = [];
        $cells = [];
        foreach ($this->columns as $column) {
            $field = $column->getField();
            Arr::set($projected, $field, Arr::get($row, $field));
            if ($column->isFormatted()) {
                $cells[$field] = $column->cellHtml($row);
            }
        }
        if ($cells !== []) {
            $projected[self::CELLS] = $cells;
        }

        return $projected;
    }

    public function toArray(): array
    {
        $this->assertActionFields();
        $this->assertSelection();
        $this->assertGroup();
        $this->assertDefaultSort();
        $this->assertEdit();
        $this->assertAdd();

        return array_filter([
            'columns' => array_map(static fn (Column $column): array => $column->toArray(), $this->columns),
            'actions' => array_map(static fn (Action $action): array => $action->toArray(), $this->actions),
            'actionsTitle' => $this->actions === [] ? null : $this->labels['actions'],
            'rowTitle' => $this->actions === [] && $this->selectKey === null && $this->editUrl === null
                ? null
                : $this->rowTitleField(),
            'selection' => $this->selectKey === null ? null : array_filter([
                'key' => $this->selectKey,
                'name' => $this->selectName,
                'form' => $this->bulkActions === [] ? null : $this->id . '-bulk',
                'labels' => array_intersect_key(
                    $this->labels,
                    array_flip(['select', 'selectAll', 'selected', 'noneSelected']),
                ),
            ], static fn (mixed $value): bool => $value !== null),
            'columnToggle' => !$this->columnToggle ? null : [
                'remember' => $this->rememberColumns,
                'labels' => ['columns' => $this->labels['columns'], 'showColumns' => $this->labels['showColumns']],
            ],
            'groupBy' => $this->groupBy,
            'sort' => $this->defaultSort,
            'edit' => $this->editUrl === null ? null : array_filter([
                'url' => $this->editUrl,
                'method' => $this->editMethod,
                'csrf' => $this->csrfToken === null ? null : [
                    'token' => $this->csrfToken,
                    'field' => $this->csrfField,
                    'header' => $this->csrfHeader,
                ],
                'labels' => array_intersect_key($this->labels, array_flip(self::EDIT_LABELS)),
            ], static fn (mixed $value): bool => $value !== null),
            'add' => $this->addUrl === null ? null : [
                'url' => $this->addUrl,
                'method' => $this->addMethod,
                'labels' => array_intersect_key($this->labels, array_flip(self::ADD_LABELS)),
            ],
            'summary' => $this->totals() === [] && $this->groupBy === null ? null : array_intersect_key(
                $this->labels,
                array_flip([...Aggregate::FUNCTIONS, 'groupRow', 'groupRows', 'noGroup', 'decimal', 'thousands']),
            ),
            'emptyHtml' => $this->renderEmpty(),
            'noMatchesHtml' => $this->renderNoMatches(),
            'failedHtml' => $this->url === null ? null : $this->renderFailed(),
            'url' => $this->url,
            'pageSize' => $this->pageSize,
            'pageSizes' => $this->pageSizes,
            'searchable' => $this->searchable,
            'export' => $this->export,
            'language' => $this->language(),
            'options' => $this->options,
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    public function render(): string
    {
        if ($this->columns === []) {
            throw new LogicException(sprintf('Grid "%s" has no columns.', $this->id));
        }

        $caption = $this->caption === null ? '' : Html::tag(
            'caption',
            ['class' => $this->captionHidden ? 'visually-hidden' : null],
            Html::escape($this->caption),
        );

        $filters = $this->renderFilters();
        $this->assertSelection();
        $this->assertGroup();
        $this->assertDefaultSort();
        $this->assertEdit();
        $this->assertAdd();
        $bulk = $this->renderBulkBar() . $this->renderAddBar();

        $headers = '';
        if ($this->selectKey !== null) {
            $headers .= Html::tag('th', ['scope' => 'col', 'class' => 'caelrik-grid-select'], Html::tag('input', [
                'type' => 'checkbox',
                'class' => 'form-check-input',
                'aria-label' => $this->labels['selectAll'],
                'data-caelrik-select-all' => true,
            ]));
        }
        foreach ($this->columns as $column) {
            $headers .= Html::tag('th', ['scope' => 'col'], Html::escape($column->getTitle()));
        }
        if ($this->actions !== []) {
            $this->assertActionFields();
            $header = ['scope' => 'col', 'class' => 'caelrik-grid-actions'];
            $headers .= Html::tag('th', $header, Html::escape($this->labels['actions']));
        }

        $body = '';
        if ($this->url === null) {
            foreach ($this->sortedRows() as $row) {
                $cells = $this->selectKey === null ? '' : Html::tag(
                    'td',
                    ['class' => 'caelrik-grid-select'],
                    $this->renderCheckbox($row),
                );
                foreach ($this->columns as $column) {
                    $value = Arr::get($row, $column->getField());
                    $data = self::filterValue($column, $value) ?? self::totalValue($column, $value);
                    $editor = $column->getEditor();
                    if ($editor !== null) {
                        $data ??= $editor->editValue($value);
                        $attributes = ['class' => 'caelrik-grid-editable', 'data-value' => $data];
                        $cells .= Html::tag('td', $attributes, $this->renderEditable($column, $editor, $row, $value));
                        continue;
                    }
                    $attributes = ['data-value' => $data];
                    $cells .= Html::tag('td', $attributes, $column->cellHtml($row));
                }
                if ($this->actions !== []) {
                    $cells .= Html::tag('td', ['class' => 'caelrik-grid-actions'], $this->renderActions($row));
                }
                $body .= Html::tag('tr', [], $cells);
            }
        }

        return $filters . $bulk . Html::tag(
            'table',
            $this->rootAttributes(['table', 'table-striped', 'table-hover', 'w-100', 'caelrik-grid']),
            $caption . Html::tag('thead', [], Html::tag('tr', [], $headers)) . Html::tag('tbody', [], $body)
            . $this->renderFooter(),
        ) . $this->renderActionModals();
    }

    /**
     * The modals of the row actions that open a form (Action::form()), once for all rows.
     */
    private function renderActionModals(): string
    {
        $html = '';
        foreach ($this->actions as $action) {
            $html .= $action->renderModal();
        }

        return $html;
    }

    /**
     * The footer: a cell per column, with the totals. A server-side grid's are written by
     * grid.js once the endpoint answers; a client-side grid's cover all its rows until then.
     */
    private function renderFooter(): string
    {
        if ($this->totals() === []) {
            return '';
        }

        $cells = $this->selectKey === null ? '' : Html::tag('td', ['class' => 'caelrik-grid-select'], '');
        foreach ($this->columns as $column) {
            $function = $column->getTotal();
            if ($function === null) {
                $cells .= Html::tag('td', [], '');
                continue;
            }
            $field = $column->getField();
            $value = $this->url !== null ? null : Aggregate::compute(
                $function,
                array_map(static fn (array $row): mixed => Arr::get($row, $field), $this->rows),
            );
            $cells .= Html::tag(
                'td',
                ['class' => 'caelrik-grid-total', 'data-caelrik-total' => $field],
                $this->renderTotal($column, $value),
            );
        }
        if ($this->actions !== []) {
            $cells .= Html::tag('td', ['class' => 'caelrik-grid-actions'], '');
        }

        return Html::tag('tfoot', [], Html::tag('tr', [], $cells));
    }

    /**
     * "Total 12,500", as grid-summary.js writes it: nothing while the value is unknown.
     */
    private function renderTotal(Column $column, int|float|null $value): string
    {
        if ($value === null) {
            return '';
        }
        $function = (string) $column->getTotal();
        $text = Aggregate::format(
            $value,
            $function,
            $column->getTotalDecimals(),
            $this->labels['decimal'],
            $this->labels['thousands'],
        );

        return Html::tag('span', ['class' => 'caelrik-grid-total-label'], Html::escape($this->labels[$function]))
            . ' ' . Html::tag('span', ['class' => 'caelrik-grid-total-value'], Html::escape($text));
    }

    /**
     * An editable cell: its value, and a button that opens the editor once the grid's
     * JavaScript runs (hidden before: it would do nothing). grid-edit.js writes the same.
     *
     * @param array<string, mixed> $row
     */
    private function renderEditable(Column $column, Editor $editor, array $row, mixed $value): string
    {
        $name = strtr($this->labels['edit'], [
            '{column}' => $column->getTitle(),
            '{row}' => Arr::toText(Arr::get($row, $this->rowTitleField())),
        ]);

        return Html::tag('span', ['class' => 'caelrik-grid-value'], Html::escape($this->editText($editor, $value)))
            . Html::tag('button', [
                'type' => 'button',
                'class' => 'btn btn-link btn-sm caelrik-grid-edit',
                'aria-label' => $name,
                'data-caelrik-edit' => $column->getField(),
            ], self::PENCIL);
    }

    /**
     * An editable value as the grid shows it: an option's label, Yes or No.
     */
    private function editText(Editor $editor, mixed $value): string
    {
        $options = $editor->getOptions();
        $key = $editor->editValue($value);

        return match (true) {
            $editor->getType() === Editor::SELECT && $key !== null && array_key_exists($key, $options)
                => $options[$key],
            $editor->getType() === Editor::BOOLEAN && $key !== null && $key !== ''
                => $this->labels[in_array($key, ['1', 'true'], true) ? 'yes' : 'no'],
            default => Arr::toText($value),
        };
    }

    /**
     * Editable columns need inlineEdit(), whose URL only reads declared columns.
     */
    private function assertEdit(): void
    {
        $editable = array_filter($this->columns, static fn (Column $column): bool => $column->getEditor() !== null);
        if ($editable === []) {
            return;
        }
        if ($this->editUrl === null) {
            throw new LogicException(sprintf('Grid "%s" has editable columns: call inlineEdit() too.', $this->id));
        }
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?)\}/', $this->editUrl, $matches);
        foreach ($matches[1] as $field) {
            if (!in_array($field, $this->fields(), true)) {
                throw new LogicException(sprintf(
                    'The inline edit URL of grid "%s" reads {%s}: add a column for it (it can be hidden).',
                    $this->id,
                    $field,
                ));
            }
        }
    }

    private function assertAdd(): void
    {
        if ($this->addUrl !== null && $this->editUrl === null) {
            throw new LogicException(sprintf(
                'Grid "%s" adds rows with its inline editors: call inlineEdit() too, and make columns editable().',
                $this->id,
            ));
        }
    }

    /**
     * The Add row button, hidden until the grid's JavaScript shows it (it needs it).
     */
    private function renderAddBar(): string
    {
        if ($this->addUrl === null) {
            return '';
        }

        return Html::tag('div', ['class' => 'caelrik-grid-add-bar mb-3', 'hidden' => true], Html::tag('button', [
            'type' => 'button',
            'class' => 'btn btn-primary btn-sm caelrik-grid-add',
            'data-caelrik-grid-add' => $this->id,
        ], Html::tag('span', ['aria-hidden' => 'true'], '+') . ' ' . Html::escape($this->labels['add'])));
    }

    /**
     * Client-side rows, sorted by the group field when grouped, so that groups read in order
     * without JavaScript too.
     *
     * @return list<array<string, mixed>>
     */
    private function sortedRows(): array
    {
        $rows = $this->rows;
        $field = $this->groupBy;
        if ($field !== null) {
            usort($rows, static function (array $a, array $b) use ($field): int {
                $first = Arr::get($a, $field);
                $second = Arr::get($b, $field);

                return is_numeric($first) && is_numeric($second)
                    ? $first <=> $second
                    : strnatcasecmp(Arr::toText($first), Arr::toText($second));
            });
        }

        return $rows;
    }

    /**
     * Column totals, field => function.
     *
     * @return array<string, string>
     */
    private function totals(): array
    {
        $totals = [];
        foreach ($this->columns as $column) {
            if ($column->getTotal() !== null) {
                $totals[$column->getField()] = $column->getTotal();
            }
        }

        return $totals;
    }

    /**
     * The labels of DataTables' own texts that differ from the defaults, as its `language` option.
     *
     * @return array<string, mixed>
     */
    private function language(): array
    {
        $language = [];
        foreach (self::LANGUAGE as $label => [$path, $isHtml]) {
            $text = $this->labels[$label];
            if ($text === self::LABELS[$label]) {
                continue;
            }
            $text = strtr($isHtml ? Html::escape($text) : $text, self::LANGUAGE_PLACEHOLDERS);
            $keys = explode('.', $path);
            $last = array_pop($keys);
            $node = &$language;
            foreach ($keys as $key) {
                $node[$key] ??= [];
                $node = &$node[$key];
            }
            $node[$last] = $text;
            unset($node);
        }

        return $language;
    }

    private function assertDefaultSort(): void
    {
        if ($this->defaultSort === null) {
            return;
        }
        $field = $this->defaultSort['field'];
        if (!in_array($field, $this->fields(static fn (Column $column): bool => $column->isSortable()), true)) {
            throw new LogicException(sprintf(
                'Grid "%s" is sorted by "%s" by default, which is not a sortable column.',
                $this->id,
                $field,
            ));
        }
    }

    private function assertGroup(): void
    {
        if ($this->groupBy !== null && !in_array($this->groupBy, $this->fields(), true)) {
            throw new LogicException(sprintf(
                'Grid "%s" is grouped by "%s", which is not a column: add one (it can be hidden).',
                $this->id,
                $this->groupBy,
            ));
        }
    }

    /**
     * The number a total reads in a client-side cell: 1250.5, true as 1.
     */
    private static function totalValue(Column $column, mixed $value): ?string
    {
        if ($column->getTotal() === null) {
            return null;
        }
        $number = Aggregate::number($value);

        return $number === null ? null : (string) $number;
    }

    /**
     * A row's buttons, named with the row's title ("Delete Ada Lovelace").
     *
     * @param array<string, mixed> $row
     */
    private function renderActions(array $row): string
    {
        $title = Arr::toText(Arr::get($row, $this->rowTitleField()));
        $buttons = '';
        foreach ($this->actions as $action) {
            $name = trim($action->getLabel() . ' ' . $title);
            $ariaLabel = $action->hasAriaLabel() ? null : $name;
            $buttons .= $action->render($row, small: true, ariaLabel: $ariaLabel, modal: false);
        }

        return Html::tag('div', ['class' => 'caelrik-grid-action-list'], $buttons);
    }

    /**
     * The empty state, as DataTables shows it in the table's only row: a title, a description
     * and an action, all escaped.
     */
    private function renderEmpty(): string
    {
        $title = Html::escape($this->emptyTitle ?? $this->labels['empty']);
        $html = Html::tag('p', ['class' => 'caelrik-grid-empty-title'], $title);
        if ($this->emptyDescription !== null) {
            $description = Html::escape($this->emptyDescription);
            $html .= Html::tag('p', ['class' => 'caelrik-grid-empty-description'], $description);
        }
        if ($this->emptyAction !== null) {
            $action = $this->emptyAction->render(small: true);
            $html .= Html::tag('div', ['class' => 'caelrik-grid-empty-action'], $action);
        }

        return Html::tag('div', ['class' => 'caelrik-grid-empty'], $html);
    }

    /**
     * The endpoint's answer could not be used: say so, with a button that asks again (grid.js).
     * The console says why.
     */
    private function renderFailed(): string
    {
        $button = Html::tag('button', [
            'type' => 'button',
            'class' => 'btn btn-sm btn-outline-secondary caelrik-action-button',
            'data-caelrik-grid-retry' => true,
        ], Html::escape($this->labels['retry']));

        return Html::tag('div', ['class' => 'caelrik-grid-empty caelrik-grid-failed', 'role' => 'alert'], Html::tag(
            'p',
            ['class' => 'caelrik-grid-empty-title'],
            Html::escape($this->labels['loadFailed']),
        ) . Html::tag('div', ['class' => 'caelrik-grid-empty-action'], $button));
    }

    /**
     * Search or filters match no row: say so, with a button that clears them (grid.js).
     */
    private function renderNoMatches(): string
    {
        $button = Html::tag('button', [
            'type' => 'button',
            'class' => 'btn btn-sm btn-outline-secondary caelrik-action-button',
            'data-caelrik-grid-reset' => true,
        ], Html::escape($this->labels['reset']));

        return Html::tag(
            'div',
            ['class' => 'caelrik-grid-empty'],
            Html::tag('p', ['class' => 'caelrik-grid-empty-title'], Html::escape($this->labels['noMatches']))
            . Html::tag('div', ['class' => 'caelrik-grid-empty-action'], $button),
        );
    }

    /**
     * A row's checkbox: named "Select Ada Lovelace", and part of the bulk form, so that
     * without JavaScript a bulk action posts the checked rows.
     *
     * @param array<string, mixed> $row
     */
    private function renderCheckbox(array $row): string
    {
        $title = Arr::toText(Arr::get($row, $this->rowTitleField()));

        return Html::tag('input', [
            'type' => 'checkbox',
            'class' => 'form-check-input',
            'name' => $this->selectName . '[]',
            'value' => Arr::toText(Arr::get($row, (string) $this->selectKey)),
            'form' => $this->bulkActions === [] ? null : $this->id . '-bulk',
            'aria-label' => trim($this->labels['select'] . ' ' . $title),
            'data-caelrik-select' => true,
        ]);
    }

    /**
     * The bulk form: the number of rows selected (a status) and the bulk actions.
     */
    private function renderBulkBar(): string
    {
        if ($this->selectKey === null || $this->bulkActions === []) {
            return '';
        }

        $csrf = '';
        $buttons = '';
        foreach ($this->bulkActions as $action) {
            $csrf = $csrf !== '' ? $csrf : $action->renderCsrfField();
            $buttons .= $action->renderBulkButton();
        }
        $status = Html::tag(
            'span',
            ['class' => 'caelrik-grid-selected', 'role' => 'status', 'data-caelrik-selected' => true],
            Html::escape($this->labels['noneSelected']),
        );

        return Html::tag('form', [
            'id' => $this->id . '-bulk',
            'method' => 'post',
            'class' => 'caelrik-action caelrik-grid-bulk d-flex flex-wrap align-items-center gap-2 mb-3',
            'role' => 'group',
            'aria-label' => $this->labels['bulkActions'],
            'data-caelrik-bulk' => $this->selectName,
        ], $csrf . $status . $buttons);
    }

    private function assertSelection(): void
    {
        if ($this->bulkActions !== [] && $this->selectKey === null) {
            throw new LogicException(sprintf('Grid "%s" has bulk actions: call selectable() too.', $this->id));
        }
        if ($this->selectKey !== null && !in_array($this->selectKey, $this->fields(), true)) {
            throw new LogicException(sprintf(
                'The row key "%s" of grid "%s" is not a column: add one (it can be hidden).',
                $this->selectKey,
                $this->id,
            ));
        }
    }

    private function rowTitleField(): string
    {
        if ($this->rowTitle !== null) {
            return $this->rowTitle;
        }
        foreach ($this->columns as $column) {
            if ($column->isVisible()) {
                return $column->getField();
            }
        }

        return $this->columns[0]->getField();
    }

    /**
     * Actions only read declared columns: in server-side mode, respond() returns nothing else.
     */
    private function assertActionFields(): void
    {
        if ($this->actions === []) {
            return;
        }
        $fields = $this->fields();
        $needed = $this->rowTitle === null ? [] : [$this->rowTitle];
        foreach ($this->actions as $action) {
            foreach ($action->fields() as $field) {
                if (!in_array($field, $fields, true)) {
                    throw new LogicException(sprintf(
                        'Action "%s" of grid "%s" reads {%s}: add a column for it (it can be hidden).',
                        $action->getName(),
                        $this->id,
                        $field,
                    ));
                }
            }
        }
        foreach ($needed as $field) {
            if (!in_array($field, $fields, true)) {
                throw new LogicException(sprintf(
                    'The row title "%s" of grid "%s" is not a column.',
                    $field,
                    $this->id,
                ));
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function filterTypes(): array
    {
        $types = [];
        foreach ($this->columns as $column) {
            $filter = $column->getFilter();
            if ($filter !== null) {
                $types[$column->getField()] = self::REQUEST_TYPES[$filter->getType()];
            }
        }

        return $types;
    }

    /**
     * The value a select, yes/no or date filter compares, for client-side rows: true and
     * false as 1 and 0, dates as Y-m-d H:i:s.
     */
    private static function filterValue(Column $column, mixed $value): ?string
    {
        $type = $column->getFilter()?->getType();

        return match (true) {
            $type === null, $type === Filter::TEXT => null,
            is_bool($value) => $value ? '1' : '0',
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => Arr::toText($value),
        };
    }

    /**
     * The filter bar: a labelled field per filtered column and a button that clears them.
     * It is hidden until the grid's JavaScript runs, as it needs it to filter.
     */
    private function renderFilters(): string
    {
        $fields = '';

        foreach ($this->columns as $column) {
            $filter = $column->getFilter();
            if ($filter === null) {
                continue;
            }

            $field = $column->getField();
            $id = $this->id . '-filter-' . str_replace('.', '-', $field);
            $title = Html::escape($column->getTitle());
            $data = ['data-caelrik-filter' => $field];

            if ($filter->getType() === Filter::DATE_RANGE) {
                // A group named by the column title, with a From and a To date.
                $inputs = '';
                foreach (['from', 'to'] as $end) {
                    $endId = $id . '-' . $end;
                    $label = Html::escape($this->labels[$end]);
                    $input = $data + ['type' => 'date', 'class' => 'form-control', 'id' => $endId];
                    $inputs .= Html::tag('label', ['class' => 'visually-hidden', 'for' => $endId], $label)
                        . Html::tag('input', $input + ['data-caelrik-filter-end' => $end]);
                }
                $legend = Html::tag('legend', ['class' => 'form-label fs-6 mb-2'], $title);
                $group = Html::tag('div', ['class' => 'input-group'], $inputs);
                $fields .= Html::tag('fieldset', ['class' => 'col-sm-6 col-lg-4'], $legend . $group);
                continue;
            }

            if ($filter->getType() === Filter::TEXT) {
                $input = ['type' => 'search', 'class' => 'form-control', 'id' => $id, 'autocomplete' => 'off'];
                $control = Html::tag('input', $data + $input);
            } else {
                $options = $filter->getType() === Filter::BOOLEAN
                    ? ['1' => $this->labels['yes'], '0' => $this->labels['no']]
                    : $filter->getOptions();
                $html = Html::tag('option', ['value' => ''], Html::escape($this->labels['any']));
                foreach ($options as $value => $label) {
                    $html .= Html::tag('option', ['value' => (string) $value], Html::escape($label));
                }
                $control = Html::tag('select', $data + ['class' => 'form-select', 'id' => $id], $html);
            }

            $label = Html::tag('label', ['class' => 'form-label', 'for' => $id], $title);
            $fields .= Html::tag('div', ['class' => 'col-sm-6 col-lg-3'], $label . $control);
        }

        if ($fields === '') {
            return '';
        }

        $clear = Html::tag('div', ['class' => 'col-auto'], Html::tag(
            'button',
            ['type' => 'button', 'class' => 'btn btn-outline-secondary', 'data-caelrik-filter-clear' => true],
            Html::escape($this->labels['clear']),
        ));

        return Html::tag('div', [
            'class' => 'caelrik-grid-filters row g-3 align-items-end mb-3',
            'id' => $this->id . '-filters',
            'role' => 'search',
            'aria-label' => $this->labels['filters'],
            'hidden' => true,
        ], $fields . $clear);
    }

    /**
     * @param (callable(Column): bool)|null $filter
     * @return list<string>
     */
    private function fields(?callable $filter = null): array
    {
        $columns = $filter === null ? $this->columns : array_filter($this->columns, $filter);

        return array_values(array_map(static fn (Column $column): string => $column->getField(), $columns));
    }
}
