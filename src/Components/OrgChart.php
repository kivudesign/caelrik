<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use Caelrik\Ui\Support\Url;
use InvalidArgumentException;
use LogicException;

/**
 * An organization chart: people in nested lists, drawn as a tree by CSS (connectors are
 * borders, no inline styles), and made interactive by a small script. Screen readers hear
 * lists and their levels. In a narrow container it becomes an indented list; otherwise it
 * scrolls sideways. Without JavaScript, everyone loaded is shown, with their links.
 * - collapsible(): each manager gets a button that shows or hides their team ("Ada Lovelace's
 *   team, 3 people"), with aria-expanded; expandLevels() sets how deep it opens.
 * - search(): a field finds people by name or job title, opens their teams and goes to them.
 * - controls(): buttons that show or hide every team, and on each manager a button that shows
 *   only their team, with a path back up.
 * - selectable(): choosing a person sends caelrik:select. Hovering or focusing a person
 *   highlights them, their managers up to the top, and their team.
 * - teamUrl(): teams loaded from an endpoint the first time they are opened.
 *
 *     OrgChart::make('team')->label('Engineering')
 *         ->node('ada', 'Ada Lovelace', 'CTO')
 *         ->node('alan', 'Alan Turing', 'Lead engineer', parent: 'ada');
 */
final class OrgChart extends Component
{
    public const LABELS = [
        'team' => "{name}'s team, {count} people",
        'teamOne' => "{name}'s team, 1 person",
        'find' => 'Find a person',
        'found' => '{count} people found. Press Enter to go to each one.',
        'foundOne' => '1 person found.',
        'foundNone' => 'Nobody found.',
        'match' => '{index} of {count}: {name}',
        'expandAll' => 'Show every team',
        'collapseAll' => 'Hide every team',
        'focus' => "Show only {name}'s team",
        'focused' => "Showing {name}'s team.",
        'everyone' => 'Everyone',
        'path' => 'Team shown',
        'loading' => "Loading {name}'s team…",
        'loadFailed' => "{name}'s team could not be loaded.",
    ];

    private string $label = '';
    private bool $collapsible = false;
    private ?int $expandLevels = null;
    private bool $search = false;
    private bool $controls = false;
    private bool $selectable = false;
    private ?string $teamUrl = null;
    private ?string $team = null;

    /**
     * @var array<string, array{
     *     name: string, title: ?string, parent: ?string, image: ?string, url: ?string, teamSize: ?int
     * }>
     */
    private array $nodes = [];

    /** @var array<string, string> */
    private array $labels = self::LABELS;

    public static function name(): string
    {
        return 'orgchart';
    }

    /**
     * Names the chart: its region and its top list.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * A person: their job title, the id of their manager, a picture and a link. With teamUrl(),
     * teamSize is the number of people under someone whose team is not in the page yet: it is
     * loaded when it is opened.
     */
    public function node(
        string $id,
        string $name,
        ?string $title = null,
        ?string $parent = null,
        ?string $image = null,
        ?string $url = null,
        ?int $teamSize = null,
    ): self {
        if (isset($this->nodes[$id])) {
            throw new InvalidArgumentException(sprintf('There is already a person "%s".', $id));
        }
        if (trim($name) === '') {
            throw new InvalidArgumentException('A person in an org chart needs a name.');
        }
        if ($teamSize !== null && $teamSize < 0) {
            throw new InvalidArgumentException(sprintf('The team of "%s" cannot have fewer than 0 people.', $id));
        }
        $this->nodes[$id] = [
            'name' => $name,
            'title' => $title,
            'parent' => $parent,
            'image' => $image,
            'url' => $url === null ? null : Url::safe($url),
            'teamSize' => $teamSize,
        ];

        return $this;
    }

    /**
     * People from rows (arrays, or objects with public properties), such as database rows.
     *
     * @param iterable<array<string, mixed>|object> $rows
     */
    public function fromRows(
        iterable $rows,
        string $id = 'id',
        string $parent = 'parent_id',
        string $name = 'name',
        string $title = 'title',
        ?string $image = null,
        ?string $url = null,
        ?string $teamSize = null,
    ): self {
        foreach ($rows as $row) {
            $value = static function (?string $key) use ($row): ?string {
                if ($key === null) {
                    return null;
                }
                $field = is_array($row) ? ($row[$key] ?? null) : ($row->{$key} ?? null);

                return $field === null || $field === '' ? null : (string) $field;
            };
            $size = $value($teamSize);
            $this->node(
                (string) $value($id),
                (string) $value($name),
                $value($title),
                $value($parent),
                $value($image),
                $value($url),
                $size === null ? null : (int) $size,
            );
        }

        return $this;
    }

    /**
     * A button on each manager shows or hides their team (needs JavaScript).
     */
    public function collapsible(bool $collapsible = true): self
    {
        $this->collapsible = $collapsible;

        return $this;
    }

    /**
     * How many levels are open at first (1: the top people only); all by default.
     */
    public function expandLevels(?int $levels): self
    {
        if ($levels !== null && $levels < 1) {
            throw new InvalidArgumentException('An org chart opens 1 level or more.');
        }
        $this->expandLevels = $levels;
        $this->collapsible = $this->collapsible || $levels !== null;

        return $this;
    }

    /**
     * A field that finds people by name or job title (needs JavaScript): it highlights them,
     * opens their teams, and Enter goes from one to the next. It finds the people in the page.
     */
    public function search(bool $search = true): self
    {
        $this->search = $search;

        return $this;
    }

    /**
     * Buttons that show or hide every team, and on each manager a button that shows only their
     * team, with a path back to everyone (needs JavaScript; makes the chart collapsible).
     */
    public function controls(bool $controls = true): self
    {
        $this->controls = $controls;
        $this->collapsible = $this->collapsible || $controls;

        return $this;
    }

    /**
     * Choosing a person (a click, or their name's button) sends caelrik:select from the chart,
     * with {id, name, title}. A person with a url keeps their link.
     */
    public function selectable(bool $selectable = true): self
    {
        $this->selectable = $selectable;

        return $this;
    }

    /**
     * Loads a team the first time it is opened: {id} is the manager's id. The endpoint answers
     * the team as an org chart with the same id, made with team($id). Without JavaScript the
     * button is a link to the same address. Makes the chart collapsible.
     */
    public function teamUrl(?string $url): self
    {
        $this->teamUrl = $url === null ? null : Url::safe($url);
        $this->collapsible = $this->collapsible || $url !== null;

        return $this;
    }

    /**
     * This chart is the team of one person, as teamUrl()'s endpoint answers it: the people who
     * report to them are at the top.
     */
    public function team(?string $managerId): self
    {
        $this->team = $managerId;

        return $this;
    }

    /**
     * @param array<string, string> $labels
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!array_key_exists($key, self::LABELS)) {
                throw new InvalidArgumentException(sprintf('Unknown org chart label "%s".', $key));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    public function toArray(): array
    {
        $options = $this->expandLevels === null ? [] : ['expandLevels' => $this->expandLevels];
        if ($this->selectable) {
            $options['selectable'] = true;
        }
        if ($this->teamUrl !== null) {
            $options['teamUrl'] = $this->teamUrl;
        }
        if ($this->interactive()) {
            $options['labels'] = array_intersect_key($this->labels, array_flip([
                'team', 'teamOne', 'found', 'foundOne', 'foundNone', 'match', 'focus', 'focused',
                'everyone', 'loading', 'loadFailed',
            ]));
        }

        return $options;
    }

    public function render(): string
    {
        if (trim($this->label) === '') {
            throw new LogicException(sprintf('Org chart "%s" needs a label.', $this->id));
        }
        if ($this->nodes === []) {
            throw new LogicException(sprintf('Org chart "%s" has nobody.', $this->id));
        }
        $children = [];
        $roots = [];
        foreach ($this->nodes as $id => $node) {
            $parent = $node['parent'];
            if ($parent === null || ($this->team !== null && $parent === $this->team)) {
                $roots[] = (string) $id;
            } elseif (!isset($this->nodes[$parent])) {
                throw new LogicException(sprintf('"%s" reports to an unknown person "%s".', $id, $parent));
            } else {
                $children[$parent][] = (string) $id;
            }
        }
        $seen = [];
        $labelId = $this->id . '-label';
        $tree = $this->list($roots, $children, $seen, 1, [
            'class' => 'caelrik-orgchart-tree',
            'aria-labelledby' => $labelId,
        ]);
        if (count($seen) !== count($this->nodes)) {
            $loop = array_diff(array_map('strval', array_keys($this->nodes)), array_keys($seen));
            throw new LogicException(sprintf('Org chart "%s" has a loop: %s.', $this->id, implode(', ', $loop)));
        }

        return Html::tag('div', $this->rootAttributes([
            'caelrik-orgchart',
            $this->collapsible ? 'is-collapsible' : null,
            $this->selectable ? 'is-selectable' : null,
        ]), Html::tag('p', ['id' => $labelId, 'class' => 'caelrik-orgchart-label'], Html::escape($this->label))
            . $this->tools()
            . ($this->controls
                ? Html::tag('nav', [
                    'class' => 'caelrik-orgchart-path',
                    'aria-label' => $this->labels['path'],
                    'hidden' => true,
                ], '')
                : '')
            . Html::tag('div', [
                'class' => 'caelrik-orgchart-scroll',
                'role' => 'region',
                'aria-labelledby' => $labelId,
                'tabindex' => '0',
            ], $tree)
            . ($this->interactive()
                ? Html::tag('p', [
                    'class' => 'visually-hidden',
                    'role' => 'status',
                    'data-caelrik-orgchart-status' => true,
                ], '')
                : ''));
    }

    private function interactive(): bool
    {
        return $this->search || $this->controls || $this->selectable || $this->teamUrl !== null;
    }

    /**
     * The search field, and the buttons that show or hide every team: hidden without JavaScript.
     */
    private function tools(): string
    {
        if (!$this->search && !$this->controls) {
            return '';
        }
        $tools = '';
        if ($this->search) {
            $fieldId = $this->id . '-find';
            $tools .= Html::tag(
                'div',
                ['class' => 'caelrik-orgchart-find', 'role' => 'search'],
                Html::tag('label', ['for' => $fieldId, 'class' => 'form-label'], Html::escape($this->labels['find']))
                . Html::tag('input', [
                    'type' => 'search',
                    'id' => $fieldId,
                    'class' => 'form-control form-control-sm',
                    'autocomplete' => 'off',
                    'data-caelrik-orgchart-find' => true,
                ]),
            );
        }
        if ($this->controls) {
            $button = fn (string $label, string $data, string $icon): string => Html::tag('button', [
                'type' => 'button',
                'class' => 'btn btn-sm btn-outline-secondary',
                $data => true,
            ], Icon::make($icon) . Html::escape($this->labels[$label]));
            $tools .= Html::tag(
                'div',
                ['class' => 'caelrik-orgchart-all'],
                $button('expandAll', 'data-caelrik-orgchart-expand-all', 'arrows-expand')
                . $button('collapseAll', 'data-caelrik-orgchart-collapse-all', 'arrows-collapse'),
            );
        }

        return Html::tag('div', ['class' => 'caelrik-orgchart-tools'], $tools);
    }

    /**
     * @param list<string> $ids
     * @param array<string, list<string>> $children
     * @param array<string, true> $seen
     * @param array<string, string> $attributes
     */
    private function list(array $ids, array $children, array &$seen, int $level, array $attributes): string
    {
        $items = '';
        foreach ($ids as $id) {
            $seen[$id] = true;
            $node = $this->nodes[$id];
            $team = $children[$id] ?? [];
            $listId = $this->id . '-team-' . self::slug($id);
            // A team that is not in the page yet: loaded from teamUrl() when it is opened.
            $later = $team === [] && $this->teamUrl !== null && ($node['teamSize'] ?? 0) > 0;
            $count = $this->count($id, $children);
            $teamLabel = strtr($this->labels[$count === 1 ? 'teamOne' : 'team'], [
                '{name}' => $node['name'],
                '{count}' => (string) $count,
            ]);

            $name = Html::escape($node['name']);
            if ($node['url'] !== null) {
                $name = Html::tag('a', ['href' => $node['url']], $name);
            } elseif ($this->selectable) {
                $name = Html::tag('button', ['type' => 'button', 'class' => 'caelrik-orgchart-select'], $name);
            }
            $card = Avatar::make()->person($node['name'])->image($node['image'])->decorative()->render()
                . Html::tag('div', ['class' => 'caelrik-orgchart-text'], Html::tag(
                    'p',
                    ['class' => 'caelrik-orgchart-name'],
                    $name,
                ) . ($node['title'] === null || $node['title'] === ''
                    ? ''
                    : Html::tag('p', ['class' => 'caelrik-orgchart-title'], Html::escape($node['title']))));
            if ($this->collapsible && ($team !== [] || $later)) {
                $card .= Html::tag('button', [
                    'type' => 'button',
                    'class' => 'caelrik-orgchart-toggle',
                    'aria-expanded' => $later ? 'false' : 'true',
                    'aria-controls' => $listId,
                    'aria-label' => $teamLabel,
                ], Html::tag('span', ['class' => 'caelrik-orgchart-count'], (string) $count)
                    . '<span class="caelrik-orgchart-chevron" aria-hidden="true"></span>');
                if ($this->controls) {
                    $card .= Html::tag('button', [
                        'type' => 'button',
                        'class' => 'caelrik-orgchart-focus',
                        'aria-pressed' => 'false',
                        'aria-label' => strtr($this->labels['focus'], ['{name}' => $node['name']]),
                    ], Icon::make('zoom-in')->render());
                }
            }
            // Without JavaScript, a team that is not in the page is a link to it.
            if ($later) {
                $card .= Html::tag('a', [
                    'class' => 'caelrik-orgchart-more',
                    'href' => str_replace('{id}', rawurlencode($id), (string) $this->teamUrl),
                ], Html::escape($teamLabel));
            }

            $teamList = match (true) {
                $team !== [] => $this->list($team, $children, $seen, $level + 1, [
                    'class' => 'caelrik-orgchart-team',
                    'id' => $listId,
                ]),
                $later => Html::tag('ul', [
                    'class' => 'caelrik-orgchart-team',
                    'id' => $listId,
                    'hidden' => true,
                    'data-caelrik-orgchart-later' => true,
                ], ''),
                default => '',
            };
            $items .= Html::tag('li', [
                'class' => 'caelrik-orgchart-item',
                'data-level' => (string) $level,
                'data-person' => $id,
            ], Html::tag('div', ['class' => 'caelrik-orgchart-node'], $card) . $teamList);
        }

        return Html::tag('ul', $attributes, $items);
    }

    /**
     * Everyone under a person, at every level: the people in the page, and the size of the
     * teams that are not in it yet.
     *
     * @param array<string, list<string>> $children
     */
    private function count(string $id, array $children): int
    {
        if (!isset($children[$id])) {
            return $this->teamUrl === null ? 0 : ($this->nodes[$id]['teamSize'] ?? 0);
        }
        $count = 0;
        foreach ($children[$id] as $child) {
            $count += 1 + $this->count($child, $children);
        }

        return $count;
    }

    /**
     * An id as a part of an HTML id: as it is when it can be, a hash of it otherwise.
     */
    private static function slug(string $id): string
    {
        return preg_match('/^[A-Za-z0-9_-]+$/', $id) === 1 ? $id : 'h' . substr(md5($id), 0, 10);
    }
}
