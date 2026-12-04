<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Components;

use Caelrik\Ui\Components\OrgChart;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrgChartTest extends TestCase
{
    public function testPeopleInNestedListsNamedByTheChart(): void
    {
        $html = OrgChart::make('team')->label('Engineering <R&D>')
            ->node('ada', 'Ada Lovelace', 'CTO', url: '/people/ada')
            ->node('alan', 'Alan <Turing>', parent: 'ada', image: '/alan.jpg')
            ->render();

        self::assertStringStartsWith(
            '<div id="team" class="caelrik-orgchart" data-caelrik="orgchart" data-caelrik-options="{}">'
            . '<p id="team-label" class="caelrik-orgchart-label">Engineering &lt;R&amp;D&gt;</p>'
            . '<div class="caelrik-orgchart-scroll" role="region" aria-labelledby="team-label" tabindex="0">'
            . '<ul class="caelrik-orgchart-tree" aria-labelledby="team-label">'
            . '<li class="caelrik-orgchart-item" data-level="1" data-person="ada">'
            . '<div class="caelrik-orgchart-node"><span class="caelrik-avatar caelrik-avatar-md text-bg-',
            $html,
        );
        self::assertStringContainsString(
            '<div class="caelrik-orgchart-text"><p class="caelrik-orgchart-name"><a href="/people/ada">Ada Lovelace</a></p>'
            . '<p class="caelrik-orgchart-title">CTO</p></div></div>'
            . '<ul class="caelrik-orgchart-team" id="team-team-ada">'
            . '<li class="caelrik-orgchart-item" data-level="2" data-person="alan">',
            $html,
        );
        // The picture is decorative: the name is written next to it.
        self::assertStringContainsString('aria-hidden="true"><img src="/alan.jpg" alt=""', $html);
        self::assertStringContainsString('<p class="caelrik-orgchart-name">Alan &lt;Turing&gt;</p></div></div></li></ul>', $html);
        // Not collapsible: no buttons.
        self::assertStringNotContainsString('<button', $html);
        self::assertStringNotContainsString('style=', $html);
    }

    public function testCollapsibleTeamsAndRows(): void
    {
        $rows = [
            ['id' => 1, 'parent_id' => null, 'name' => 'Grace', 'title' => 'CEO'],
            (object) ['id' => 2, 'parent_id' => 1, 'name' => 'Ada', 'title' => ''],
            ['id' => 3, 'parent_id' => 2, 'name' => 'Alan', 'title' => 'Engineer'],
            ['id' => 4, 'parent_id' => 1, 'name' => 'Katherine', 'title' => 'CFO'],
            ['id' => 'x y', 'parent_id' => 4, 'name' => 'Dorothy'],
        ];
        $chart = OrgChart::make('co')->label('Company')->fromRows($rows)->expandLevels(2)
            ->labels(['team' => 'Équipe de {name} : {count}', 'teamOne' => 'Équipe de {name} : une personne']);
        self::assertSame(['expandLevels' => 2], $chart->toArray());
        $html = $chart->render();

        self::assertStringContainsString('class="caelrik-orgchart is-collapsible"', $html);
        // Everyone under Grace counts: 4 people.
        self::assertStringContainsString(
            '<button type="button" class="caelrik-orgchart-toggle" aria-expanded="true" aria-controls="co-team-1" '
            . 'aria-label="Équipe de Grace : 4"><span class="caelrik-orgchart-count">4</span>'
            . '<span class="caelrik-orgchart-chevron" aria-hidden="true"></span></button>',
            $html,
        );
        self::assertStringContainsString('aria-label="Équipe de Ada : une personne"', $html);
        // An empty title writes nothing; people without a team have no button.
        self::assertStringContainsString('<p class="caelrik-orgchart-name">Ada</p></div><button', $html);
        self::assertSame(3, substr_count($html, '<button'));
        self::assertStringContainsString('id="co-team-4"', $html);
        // An id that cannot be part of an HTML id is hashed.
        $hashed = OrgChart::make('h')->label('H')->node('a b', 'A')->node('c', 'C', parent: 'a b')->render();
        self::assertMatchesRegularExpression('/<ul class="caelrik-orgchart-team" id="h-team-h[0-9a-f]{10}">/', $hashed);
        self::assertSame(1, preg_match('/<li class="caelrik-orgchart-item" data-level="3" data-person="3">/', $html));
    }

    public function testSearchControlsAndSelection(): void
    {
        $chart = OrgChart::make('co')->label('Company')
            ->node('grace', 'Grace Hopper', 'CEO')
            ->node('ada', 'Ada Lovelace', 'CTO', parent: 'grace', url: '/people/ada')
            ->node('alan', 'Alan Turing', parent: 'ada')
            ->search()->controls()->selectable()
            ->labels(['find' => 'Trouver', 'focus' => 'Seulement l\'équipe de {name}']);
        $html = $chart->render();

        self::assertStringContainsString('class="caelrik-orgchart is-collapsible is-selectable"', $html);
        self::assertStringContainsString(
            '<div class="caelrik-orgchart-tools"><div class="caelrik-orgchart-find" role="search">'
            . '<label for="co-find" class="form-label">Trouver</label>'
            . '<input type="search" id="co-find" class="form-control form-control-sm" autocomplete="off" '
            . 'data-caelrik-orgchart-find></div><div class="caelrik-orgchart-all">'
            . '<button type="button" class="btn btn-sm btn-outline-secondary" data-caelrik-orgchart-expand-all>',
            $html,
        );
        self::assertStringContainsString('Show every team</button>', $html);
        self::assertStringContainsString('data-caelrik-orgchart-collapse-all>', $html);
        self::assertStringContainsString('<nav class="caelrik-orgchart-path" aria-label="Team shown" hidden></nav>', $html);
        self::assertStringContainsString(
            '<button type="button" class="caelrik-orgchart-focus" aria-pressed="false" '
            . 'aria-label="Seulement l&apos;équipe de Grace Hopper">',
            $html,
        );
        // Only managers can show their team alone.
        self::assertSame(2, substr_count($html, 'class="caelrik-orgchart-focus"'));
        // Selectable: a name is a button, a person with a url keeps their link.
        self::assertStringContainsString(
            '<p class="caelrik-orgchart-name"><button type="button" class="caelrik-orgchart-select">Grace Hopper</button></p>',
            $html,
        );
        self::assertStringContainsString('<p class="caelrik-orgchart-name"><a href="/people/ada">Ada Lovelace</a></p>', $html);
        self::assertStringContainsString('<p class="visually-hidden" role="status" data-caelrik-orgchart-status></p>', $html);
        $options = $chart->toArray();
        self::assertTrue($options['selectable']);
        self::assertSame('{count} people found. Press Enter to go to each one.', $options['labels']['found']);
        self::assertArrayNotHasKey('find', $options['labels']);
    }

    public function testTeamsLoadedLaterAndTheTeamAnEndpointAnswers(): void
    {
        $rows = [
            ['id' => 1, 'parent_id' => null, 'name' => 'Grace', 'size' => null],
            ['id' => 2, 'parent_id' => 1, 'name' => 'Ada', 'size' => 12],
            ['id' => 3, 'parent_id' => 1, 'name' => 'Katherine', 'size' => 0],
        ];
        $chart = OrgChart::make('co')->label('Company')->fromRows($rows, teamSize: 'size')->teamUrl('/people/{id}/team');
        self::assertSame('/people/{id}/team', $chart->toArray()['teamUrl']);
        $html = $chart->render();

        // Grace's team counts the people not loaded yet: Ada, Katherine and Ada's 12.
        self::assertStringContainsString('aria-label="Grace&apos;s team, 14 people"', $html);
        self::assertStringContainsString(
            '<button type="button" class="caelrik-orgchart-toggle" aria-expanded="false" aria-controls="co-team-2" '
            . 'aria-label="Ada&apos;s team, 12 people">',
            $html,
        );
        // Without JavaScript the team is a link; with it, an empty list filled when it opens.
        self::assertStringContainsString(
            '<a class="caelrik-orgchart-more" href="/people/2/team">Ada&apos;s team, 12 people</a></div>'
            . '<ul class="caelrik-orgchart-team" id="co-team-2" hidden data-caelrik-orgchart-later></ul></li>',
            $html,
        );
        // Nobody under Katherine: no button.
        self::assertSame(2, substr_count($html, 'class="caelrik-orgchart-toggle"'));

        // The endpoint: Ada's team, the people who report to her at the top.
        $team = OrgChart::make('co')->label("Ada's team")->team('2')
            ->node('5', 'Alan', parent: '2')
            ->node('6', 'Barbara', parent: '5')
            ->render();
        self::assertStringContainsString(
            '<ul class="caelrik-orgchart-tree" aria-labelledby="co-label"><li class="caelrik-orgchart-item" data-level="1" data-person="5">',
            $team,
        );
        self::assertStringContainsString('id="co-team-5"', $team);
    }

    public function testBrokenHierarchies(): void
    {
        $renders = [
            'no label' => static fn () => OrgChart::make()->node('a', 'A')->render(),
            'nobody' => static fn () => OrgChart::make()->label('A')->render(),
            'unknown manager' => static fn () => OrgChart::make()->label('A')->node('a', 'A', parent: 'b')->render(),
            'loop' => static fn () => OrgChart::make()->label('A')->node('r', 'Root')
                ->node('a', 'A', parent: 'b')->node('b', 'B', parent: 'a')->render(),
        ];
        foreach ($renders as $case => $render) {
            try {
                $render();
                self::fail(sprintf('%s: no error.', $case));
            } catch (LogicException $exception) {
                if ($case === 'loop') {
                    self::assertStringContainsString('has a loop: a, b.', $exception->getMessage());
                }
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * @return iterable<string, array{callable(): mixed}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'duplicate' => [static fn () => OrgChart::make()->node('a', 'A')->node('a', 'B')];
        yield 'no name' => [static fn () => OrgChart::make()->node('a', ' ')];
        yield 'levels' => [static fn () => OrgChart::make()->expandLevels(0)];
        yield 'label' => [static fn () => OrgChart::make()->labels(['nope' => 'x'])];
        yield 'team size' => [static fn () => OrgChart::make()->node('a', 'A', teamSize: -1)];
    }

    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationsAreRefused(callable $configure): void
    {
        $this->expectException(InvalidArgumentException::class);
        $configure();
    }
}
