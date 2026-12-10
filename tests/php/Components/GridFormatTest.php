<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Components;

use Caelrik\Ui\Components\Badge;
use Caelrik\Ui\Components\Grid;
use Caelrik\Ui\Components\Grid\Column;
use Caelrik\Ui\Components\Grid\Editor;
use Caelrik\Ui\Data\ArrayDataSource;
use Caelrik\Ui\Support\Html;
use LogicException;
use PHPUnit\Framework\TestCase;

final class GridFormatTest extends TestCase
{
    private function grid(): Grid
    {
        return Grid::make('orders')
            ->column('ref', 'Order')
            ->column('status', 'Status', static fn (Column $c) => $c->format(
                static fn (string $status) => Badge::make()->text(ucfirst($status))
                    ->color($status === 'paid' ? 'success' : 'warning'),
            ))
            // The row gives what is not a column, such as the id of a link.
            ->column('customer', 'Customer', static fn (Column $c) => $c->format(
                static fn (?string $name, array $row) => Html::raw(sprintf(
                    '<a href="/customers/%d">%s</a>',
                    $row['customer_id'],
                    Html::escape((string) $name),
                )),
            ))
            ->column('total', 'Total', static fn (Column $c) => $c->format(
                static fn (float $total) => '$' . number_format($total, 2) . ' <net>',
            ));
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return [
            ['ref' => 'A-1', 'status' => 'paid', 'customer' => 'Ada & co', 'customer_id' => 7, 'total' => 1250.5],
            ['ref' => 'A-2', 'status' => 'open', 'customer' => null, 'customer_id' => 8, 'total' => 12.0],
        ];
    }

    public function testAFormattedCellOfClientSideRowsIsWhatItsFunctionReturns(): void
    {
        $html = $this->grid()->rows($this->rows())->render();

        self::assertStringContainsString('<span class="badge text-bg-success">Paid</span>', $html);
        self::assertStringContainsString('<a href="/customers/7">Ada &amp; co</a>', $html);
        // A string is text.
        self::assertStringContainsString('$1,250.50 &lt;net&gt;', $html);
        self::assertStringContainsString('<td>A-1</td>', $html);
    }

    public function testRespondSendsTheValuesAndTheFormattedCells(): void
    {
        $result = $this->grid()->respond(new ArrayDataSource($this->rows()), []);

        self::assertSame('paid', $result->rows[0]['status']);
        self::assertArrayNotHasKey('customer_id', $result->rows[0]);
        self::assertSame([
            'status' => '<span class="badge text-bg-success">Paid</span>',
            'customer' => '<a href="/customers/7">Ada &amp; co</a>',
            'total' => '$1,250.50 &lt;net&gt;',
        ], $result->rows[0][Grid::CELLS]);
        self::assertSame('<a href="/customers/8"></a>', $result->rows[1][Grid::CELLS]['customer']);
        self::assertTrue($this->grid()->toArray()['columns'][1]['formatted']);
        self::assertArrayNotHasKey('formatted', $this->grid()->toArray()['columns'][0]);
    }

    public function testRowsWithoutFormattedColumnsHaveNoCells(): void
    {
        $row = Grid::make()->column('name')->rowData(['name' => 'Ada', 'password' => 'x']);

        self::assertSame(['name' => 'Ada'], $row);
    }

    public function testSortingAndSearchingUseTheValue(): void
    {
        $result = $this->grid()->respond(new ArrayDataSource($this->rows()), ['sort' => 'status', 'search' => 'open']);

        self::assertCount(1, $result->rows);
        self::assertSame('A-2', $result->rows[0]['ref']);
    }

    public function testAColumnCannotBeFormattedAndEditable(): void
    {
        $this->expectException(LogicException::class);

        Column::make('status')->editable(Editor::text())->format(static fn () => 'x');
    }

    public function testAnEditableColumnCannotBeFormatted(): void
    {
        $this->expectException(LogicException::class);

        Column::make('status')->format(static fn () => 'x')->editable(Editor::text());
    }

    public function testAFunctionReturningAnotherTypeIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('returned int');

        Column::make('n')->format(static fn () => 3)->cellHtml(['n' => 1]);
    }

    public function testWithoutAFunctionTheCellIsTheValueAsText(): void
    {
        self::assertSame('&lt;b&gt;', Column::make('n')->cellHtml(['n' => '<b>']));
        self::assertSame('Yes', Column::make('n')->format(null)->cellHtml(['n' => true]));
    }
}
