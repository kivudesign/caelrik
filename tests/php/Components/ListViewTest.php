<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Components;

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Form;
use Caelrik\Ui\Components\Form\Field;
use Caelrik\Ui\Components\ListView;
use Caelrik\Ui\Data\ArrayDataSource;
use Caelrik\Ui\Support\Icon;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ListViewTest extends TestCase
{
    private const ROWS = [
        ['id' => 1, 'title' => 'Ada <b>', 'summary' => 'An essay.', 'author' => 'Ada', 'year' => 1843,
            'cover' => '/c/1.jpg', 'alt' => 'An engine', 'secret' => 's3cret'],
        ['id' => 2, 'title' => 'Turing', 'summary' => null, 'author' => 'Alan', 'year' => 1936,
            'cover' => 'javascript:alert(1)', 'alt' => null, 'secret' => 's3cret'],
        ['id' => 3, 'title' => 'Hopper', 'summary' => 'Compilers.', 'author' => 'Grace', 'year' => 1952,
            'cover' => "java\tscript:alert(1)", 'alt' => null, 'secret' => 's3cret'],
    ];

    private function list(): ListView
    {
        return ListView::make('articles')
            ->label('Articles')
            ->title('title')
            ->link('/articles/{id}')
            ->description('summary')
            ->meta('author', 'year')
            ->image('cover', 'alt')
            ->searchable()
            ->sorts(['-year' => 'Newest first', 'title' => 'Title'])
            ->pageSize(2);
    }

    public function testRendersEachItemEscapedWithItsLinkMetaAndPicture(): void
    {
        $html = $this->list()->rows(self::ROWS)->render();

        self::assertStringContainsString('data-caelrik="listview"', $html);
        self::assertStringContainsString('<ul class="caelrik-listview-items list-unstyled" aria-label="Articles" tabindex="-1">', $html);
        self::assertStringContainsString(
            '<h3 class="caelrik-listview-title"><a href="/articles/1">Ada &lt;b&gt;</a></h3>'
            . '<p class="caelrik-listview-description">An essay.</p>'
            . '<p class="caelrik-listview-meta"><span>Ada</span><span>1843</span></p>',
            $html,
        );
        self::assertStringContainsString('<img class="caelrik-listview-image" src="/c/1.jpg" alt="An engine" loading="lazy">', $html);
        self::assertStringNotContainsString('javascript', $html);
        self::assertStringNotContainsString('script:', $html);
        self::assertStringContainsString('data-sort="{&quot;year&quot;:1843,&quot;title&quot;:&quot;Ada &lt;b&gt;&quot;}"', $html);
        self::assertStringNotContainsString('s3cret', $html);
        self::assertStringContainsString('<nav class="caelrik-listview-pager" aria-label="Pages of Articles" hidden></nav>', $html);
        self::assertStringContainsString('<label class="form-label" for="articles-search">Search</label>', $html);
        self::assertStringContainsString('<option value="-year">Newest first</option>', $html);
    }

    public function testCardsAndHeadingLevel(): void
    {
        $html = ListView::make('people')->title('name')->layout('cards', 4)->headingLevel(2)
            ->rows([['name' => 'Ada']])->render();

        self::assertStringContainsString('caelrik-listview caelrik-listview-cards', $html);
        self::assertStringContainsString('row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3', $html);
        self::assertStringContainsString('<li class="col">', $html);
        self::assertStringContainsString('<h2 class="caelrik-listview-title">Ada</h2>', $html);
        self::assertStringNotContainsString('caelrik-listview-toolbar', $html);
    }

    public function testAnEmptyListShowsItsEmptyState(): void
    {
        $html = ListView::make('notes')->title('title')
            ->emptyState('No notes yet', 'Write one.', Action::link('new', 'New note', '/notes/new'))
            ->rows([])->render();

        self::assertStringContainsString('<ul class="caelrik-listview-items list-unstyled" tabindex="-1" hidden>', $html);
        self::assertStringContainsString('<div class="caelrik-listview-empty"><p class="caelrik-listview-empty-title">No notes yet</p>', $html);
        self::assertStringContainsString('href="/notes/new"', $html);
    }

    public function testActionsAreNamedByTheTitleAndFormModalsRenderOnce(): void
    {
        $html = ListView::make('people')->title('name')
            ->actions(
                Action::request('rename', 'Rename', '/people/{id}')->method('PATCH')
                    ->form(Form::make('rename-form')->add(Field::text('name')), 'Rename {name}'),
            )
            ->rows([['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Alan']])
            ->render();

        self::assertStringContainsString('aria-label="Rename Ada"', $html);
        self::assertSame(1, substr_count($html, 'id="rename-form-modal"'));
        self::assertStringContainsString('data-values="{&quot;name&quot;:&quot;Alan&quot;}"', $html);
    }

    public function testRespondPagesSearchesAndSortsOnlyWhatTheListAllows(): void
    {
        $list = $this->list()->url('/articles/data')
            ->actions(Action::request('delete', 'Delete', '/articles/{id}')->method('DELETE'));
        $source = new ArrayDataSource(self::ROWS);

        $result = $list->respond($source, ['page' => '1', 'per_page' => '2', 'sort' => '-year'])->toArray();
        self::assertSame(['Hopper', 'Turing'], array_column($result['data'], 'title'));
        self::assertSame(3, $result['meta']['total']);
        self::assertArrayNotHasKey('secret', $result['data'][0], 'Only the fields the list shows are sent.');
        self::assertSame(['title', 'summary', 'author', 'year', 'cover', 'alt', 'id'], array_keys($result['data'][0]));

        // Search reads titles, descriptions and meta; not the hidden fields.
        self::assertSame(['Hopper'], array_column($list->respond($source, ['search' => 'grace'])->rows, 'title'));
        self::assertSame([], $list->respond($source, ['search' => 's3cret'])->rows);
        // A sort the list does not offer is ignored.
        self::assertSame([], $list->respond($source, ['sort' => 'secret'])->request->sort);
    }

    public function testRespondIgnoresSearchWhenTheListIsNotSearchable(): void
    {
        $list = ListView::make('people')->title('name')->url('/people');
        $result = $list->respond(new ArrayDataSource([['name' => 'Ada'], ['name' => 'Alan']]), ['search' => 'Ada']);

        self::assertCount(2, $result->rows);
        self::assertNull($result->request->search);
    }

    public function testOptionsForTheBrowser(): void
    {
        $options = $this->list()->url('/articles/data')->labels(['next' => 'Suivant'])->toArray();

        self::assertSame('/articles/data', $options['url']);
        self::assertSame(2, $options['pageSize']);
        self::assertTrue($options['searchable']);
        self::assertSame([['-year', 'Newest first'], ['title', 'Title']], $options['sorts']);
        self::assertSame('/articles/{id}', $options['item']['link']);
        self::assertSame(['author', 'year'], $options['item']['meta']);
        self::assertSame('Suivant', $options['labels']['next']);
    }

    public function testAnItemShowsItsPictureOrElseItsIconNeverBoth(): void
    {
        $rows = [
            ['title' => 'Cover', 'cover' => '/c/1.jpg', 'kind' => 'file-earmark-pdf'],
            ['title' => 'Report', 'cover' => null, 'kind' => 'file-earmark-pdf'],
            ['title' => 'Notes', 'cover' => 'javascript:alert(1)', 'kind' => 'no-such-icon'],
            ['title' => 'Plain', 'cover' => null, 'kind' => null],
        ];
        $list = ListView::make('files')->title('title')->image('cover')
            ->icon('file-earmark', field: 'kind', color: 'success')->rows($rows);
        $items = explode('</li>', $list->render());

        self::assertStringContainsString('<img class="caelrik-listview-image" src="/c/1.jpg"', $items[0]);
        self::assertStringNotContainsString('caelrik-listview-icon', $items[0]);
        // The row's own icon, in a tinted box hidden from screen readers.
        self::assertStringContainsString(
            '<span class="caelrik-listview-icon caelrik-listview-icon-success" aria-hidden="true">'
            . Icon::make('file-earmark-pdf')->render() . '</span>',
            $items[1],
        );
        self::assertStringNotContainsString('<img', $items[1]);
        // A refused picture and an unknown icon name: the list's icon.
        $default = Icon::make('file-earmark')->render();
        self::assertStringContainsString($default, $items[2]);
        self::assertStringContainsString($default, $items[3]);

        // Without a default icon, an item without picture or icon has neither.
        $bare = ListView::make('b')->title('title')->icon(field: 'kind')->rows([['title' => 'Plain', 'kind' => '']]);
        self::assertStringNotContainsString('caelrik-listview-icon', $bare->render());

        // A server-side list: the list's icon once in its options, a row's own icon with the row.
        $remote = ListView::make('files')->title('title')->image('cover')->url('/files')
            ->icon('file-earmark', field: 'kind', color: 'warning');
        $options = $remote->toArray();
        self::assertSame($default, $options['item']['icon']);
        self::assertSame('caelrik-listview-icon caelrik-listview-icon-warning', $options['item']['iconClass']);
        $data = $remote->respond(new ArrayDataSource($rows), [])->toArray()['data'];
        self::assertArrayNotHasKey(ListView::ICON_KEY, $data[0], 'A row with a picture sends no icon.');
        self::assertSame(Icon::make('file-earmark-pdf')->render(), $data[1][ListView::ICON_KEY]);
        self::assertSame($default, $data[2][ListView::ICON_KEY]);
        self::assertArrayNotHasKey('kind', $data[1], 'The icon is sent, not the field that names it.');

        // One icon for every item.
        $same = ListView::make('s')->title('title')->icon('star')->rows([['title' => 'A']])->render();
        self::assertStringContainsString('caelrik-listview-icon caelrik-listview-icon-primary', $same);
    }

    public function testAnItemsIconTakesTheColorItsFieldNamesOrElseTheLists(): void
    {
        $rows = [
            ['title' => 'Failed', 'state' => 'danger'],
            ['title' => 'Archived', 'state' => 'dark'],
            ['title' => 'Unknown', 'state' => 'purple'],
            ['title' => 'Empty', 'state' => null],
        ];
        $list = ListView::make('jobs')->title('title')->icon('circle', color: 'info', colorField: 'state')->rows($rows);
        $items = explode('</li>', $list->render());
        self::assertStringContainsString('caelrik-listview-icon caelrik-listview-icon-danger', $items[0]);
        self::assertStringContainsString('caelrik-listview-icon caelrik-listview-icon-dark', $items[1]);
        self::assertStringContainsString('caelrik-listview-icon caelrik-listview-icon-info', $items[2]);
        self::assertStringContainsString('caelrik-listview-icon caelrik-listview-icon-info', $items[3]);

        // With an icon per row too.
        $both = ListView::make('b')->title('title')->icon(field: 'kind', colorField: 'state')
            ->rows([['title' => 'A', 'kind' => 'bell', 'state' => 'warning']])->render();
        self::assertStringContainsString(
            '<span class="caelrik-listview-icon caelrik-listview-icon-warning" aria-hidden="true">'
            . Icon::make('bell')->render() . '</span>',
            $both,
        );

        // Server-side: the row's color is sent, not the field that names it; the icon stays in the options.
        $remote = ListView::make('jobs')->title('title')->image('cover')->url('/jobs')
            ->icon('circle', color: 'info', colorField: 'state');
        $data = $remote->respond(new ArrayDataSource([...$rows, ['title' => 'Pic', 'cover' => '/p.jpg', 'state' => 'danger']]), [])
            ->toArray()['data'];
        self::assertSame('danger', $data[0][ListView::ICON_COLOR_KEY]);
        self::assertSame('info', $data[2][ListView::ICON_COLOR_KEY]);
        self::assertArrayNotHasKey('state', $data[0]);
        self::assertArrayNotHasKey(ListView::ICON_KEY, $data[0]);
        self::assertArrayNotHasKey(ListView::ICON_COLOR_KEY, $data[4], 'A row with a picture sends no icon color.');
        self::assertSame('caelrik-listview-icon caelrik-listview-icon-info', $remote->toArray()['item']['iconClass']);
    }

    public function testRejectsBadConfiguration(): void
    {
        $cases = [
            static fn () => ListView::make('l')->title('bad field'),
            static fn () => ListView::make('l')->headingLevel(1),
            static fn () => ListView::make('l')->layout('table'),
            static fn () => ListView::make('l')->layout('cards', 7),
            static fn () => ListView::make('l')->pageSize(0),
            static fn () => ListView::make('l')->sorts(['-no way' => 'X']),
            static fn () => ListView::make('l')->labels(['nope' => 'X']),
            static fn () => ListView::make('l')->icon('star', color: 'light'),
            static fn () => ListView::make('l')->icon(field: 'bad field'),
            static fn () => ListView::make('l')->icon(colorField: 'bad field'),
        ];
        foreach ($cases as $case) {
            try {
                $case();
                self::fail('A bad argument was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }

        $this->expectException(LogicException::class);
        ListView::make('l')->render();
    }
}
