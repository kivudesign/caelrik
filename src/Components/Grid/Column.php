<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components\Grid;

use Caelrik\Ui\Data\Aggregate;
use Caelrik\Ui\Data\DataRequest;
use Caelrik\Ui\Support\Arr;
use Caelrik\Ui\Support\Html;
use Closure;
use InvalidArgumentException;
use LogicException;
use Stringable;

final class Column
{
    private string $title;
    private bool $sortable = true;
    private bool $searchable = true;
    private bool $visible = true;
    private bool $toggleable = true;
    private bool $initiallyHidden = false;
    private ?string $className = null;
    private ?string $width = null;
    private ?Filter $filter = null;
    private ?string $total = null;
    private ?int $totalDecimals = null;
    private ?Editor $editor = null;
    private ?Closure $format = null;

    /**
     * A column of a grid; Column::make() and Grid::column() are the same.
     */
    public function __construct(private readonly string $field, ?string $title = null)
    {
        if (!DataRequest::isValidField($field)) {
            throw new InvalidArgumentException(sprintf('Invalid column field "%s".', $field));
        }

        $this->title = $title ?? ucfirst(str_replace(['_', '.'], ' ', $field));
    }

    /**
     * A column, to give to Grid::addColumn().
     *
     * @param string $field The rows' field it shows: 'email', or 'customer.name' for a nested one.
     * @param string|null $title Its header; the field by default.
     */
    public static function make(string $field, ?string $title = null): self
    {
        return new self($field, $title);
    }

    /**
     * Lets the user sort by this column (the default). respond() refuses to sort by a column that
     * is not sortable.
     *
     * @param bool $sortable False to stop it.
     */
    public function sortable(bool $sortable = true): self
    {
        $this->sortable = $sortable;

        return $this;
    }

    /**
     * Includes this column in the search (the default). respond() refuses it as a search
     * field when it is not.
     *
     * @param bool $searchable False to leave it out.
     */
    public function searchable(bool $searchable = true): self
    {
        $this->searchable = $searchable;

        return $this;
    }

    /**
     * Hidden columns are still sent to the client (e.g. an id for row actions).
     */
    public function hidden(bool $hidden = true): self
    {
        $this->visible = !$hidden;

        return $this;
    }

    /**
     * With Grid::columnToggle(): false keeps the column always shown, out of the Columns menu.
     */
    public function toggleable(bool $toggleable = true): self
    {
        $this->toggleable = $toggleable;

        return $this;
    }

    /**
     * With Grid::columnToggle(): hidden until the user shows it in the Columns menu. Unlike
     * hidden(), it is a column to read, only not shown by default.
     */
    public function initiallyHidden(bool $initiallyHidden = true): self
    {
        $this->initiallyHidden = $initiallyHidden;

        return $this;
    }

    /**
     * A CSS class on the column's cells: 'text-end' for numbers.
     *
     * @param string $className The class or classes.
     */
    public function className(string $className): self
    {
        $this->className = $className;

        return $this;
    }

    /**
     * The column's width.
     *
     * @param string $width A CSS length: '5rem', '20%'.
     */
    public function width(string $width): self
    {
        $this->width = $width;

        return $this;
    }

    /**
     * A filter in the grid's filter bar: Filter::text(), select([...]), boolean() or dateRange().
     * respond() applies it on the server; it works on a column that is not searchable.
     */
    public function filter(?Filter $filter): self
    {
        $this->filter = $filter;

        return $this;
    }

    /**
     * A total in the grid's footer, over every row that passes the search and filters: 'sum',
     * 'avg', 'count', 'min' or 'max'. A grouped grid (Grid::groupBy()) totals each group too.
     * Without `$decimals`: none for a count or a whole number, 2 otherwise.
     */
    public function total(?string $function = Aggregate::SUM, ?int $decimals = null): self
    {
        if ($function !== null) {
            Aggregate::assertFunction($function);
        }
        if ($decimals !== null && ($decimals < 0 || $decimals > 10)) {
            throw new InvalidArgumentException('A total has between 0 and 10 decimals.');
        }
        $this->total = $function;
        $this->totalDecimals = $decimals;

        return $this;
    }

    /**
     * The total's function (sum, avg, count, min or max), or null for none.
     */
    public function getTotal(): ?string
    {
        return $this->total;
    }

    /**
     * The total's decimals, or null for the default.
     */
    public function getTotalDecimals(): ?int
    {
        return $this->totalDecimals;
    }

    /**
     * Lets the user change the cell in place, with an Editor: text(), number(), select([...]),
     * boolean() or date(). The grid needs an endpoint for the changes (Grid::inlineEdit()).
     */
    public function editable(?Editor $editor = null): self
    {
        if ($editor !== null && $this->format !== null) {
            throw new LogicException(sprintf('Column "%s" is formatted: it cannot be editable too.', $this->field));
        }
        $this->editor = $editor;

        return $this;
    }

    /**
     * What the cell shows, written by your function from the value and its row: a badge, a link,
     * an icon, a date or a number written your way. The grid calls it for every row it shows:
     * rows given to Grid::rows(), and rows Grid::respond() sends.
     *
     *     ->column('status', 'Status', fn (Column $c) => $c->format(
     *         fn (string $status) => Badge::make()->text(ucfirst($status))
     *             ->color($status === 'paid' ? 'success' : 'warning'),
     *     ))
     *
     * Filters and totals use the value, and so do sorting and search on the server (respond());
     * in the browser, sorting and search use the text shown, as export does. A column cannot be
     * formatted and editable(): the edited value would replace what the function wrote.
     *
     * @param (callable(mixed, array<string, mixed>): (string|Stringable|null))|null $format Gets
     *     the value (null when the row lacks it) and the whole row, as given to rows() or as your
     *     data source returns it, with fields that are not columns. It returns:
     *     - a string: text, escaped;
     *     - a Stringable (a component, Html::raw(), Laravel's HtmlString, Twig's Markup):
     *       HTML, inserted as it is; escape the values you put in Html::raw();
     *     - null: an empty cell.
     *     Null (the default) shows the value as text.
     * @throws LogicException When the column is editable().
     */
    public function format(?callable $format): self
    {
        if ($format !== null && $this->editor !== null) {
            throw new LogicException(sprintf('Column "%s" is editable: it cannot be formatted too.', $this->field));
        }
        $this->format = $format === null ? null : Closure::fromCallable($format);

        return $this;
    }

    /**
     * Whether format() writes the cells.
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public function isFormatted(): bool
    {
        return $this->format !== null;
    }

    /**
     * The cell's HTML for a row: what format() returns, a string escaped; or the value as text
     * when the column is not formatted.
     *
     * @param array<string, mixed> $row The row.
     */
    public function cellHtml(array $row): string
    {
        $value = Arr::get($row, $this->field);
        if ($this->format === null) {
            return Html::escape(Arr::toText($value));
        }
        $cell = ($this->format)($value, $row);
        if ($cell !== null && !is_string($cell) && !$cell instanceof Stringable) {
            throw new LogicException(sprintf(
                'The format of column "%s" returned %s: return a string, a Stringable or null.',
                $this->field,
                get_debug_type($cell),
            ));
        }

        return $cell === null ? '' : Html::content($cell);
    }

    /**
     * The cell's editor, or null when it cannot be changed in place.
     */
    public function getEditor(): ?Editor
    {
        return $this->editor;
    }

    /**
     * The column's filter, or null for none.
     */
    public function getFilter(): ?Filter
    {
        return $this->filter;
    }

    /**
     * The rows' field the column shows.
     */
    public function getField(): string
    {
        return $this->field;
    }

    /**
     * The column's header.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Whether the user can sort by the column.
     */
    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /**
     * Whether the search includes the column.
     */
    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * Whether the column is shown (not hidden()).
     */
    public function isVisible(): bool
    {
        return $this->visible;
    }

    /**
     * The column's options for the grid's script.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'field' => $this->field,
            'title' => $this->title,
            'sortable' => $this->sortable,
            'searchable' => $this->searchable,
            'visible' => $this->visible && !$this->initiallyHidden,
            // A hidden() column holds data, not something to show: never in the Columns menu.
            'toggleable' => $this->visible && $this->toggleable ? null : false,
            'className' => $this->className,
            'width' => $this->width,
            'filter' => $this->filter?->toArray(),
            'editor' => $this->editor?->toArray(),
            // The cells' HTML comes with the rows (Grid::respond()).
            'formatted' => $this->format === null ? null : true,
            'total' => $this->total === null ? null : array_filter(
                ['function' => $this->total, 'decimals' => $this->totalDecimals],
                static fn (mixed $value): bool => $value !== null,
            ),
        ], static fn (mixed $value): bool => $value !== null);
    }
}
