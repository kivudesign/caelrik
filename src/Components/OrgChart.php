<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Data\InvalidPersonChange;
use Caelrik\Ui\Data\NewPerson;
use Caelrik\Ui\Data\PersonChange;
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
 * - createUrl(), updateUrl(), deleteUrl(): people are added, changed, moved to another manager
 *   and removed with forms, checked by personChange() and newPerson(); the server answers with
 *   the chart rendered again, or redirects back to its page. The forms work without JavaScript.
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
        'add' => 'Add a person',
        'change' => 'Change {name}',
        'personName' => 'Name',
        'jobTitle' => 'Job title',
        'manager' => 'Reports to',
        'nobody' => 'Nobody (at the top)',
        'save' => 'Save',
        'remove' => 'Remove',
        'removePerson' => 'Remove {name}',
        'confirmRemove' => 'Remove {name}? The people who report to them stay, under their manager.',
        'cancel' => 'Cancel',
        'added' => '{name} added.',
        'changed' => '{name} changed.',
        'removed' => '{name} removed.',
        'failed' => 'The org chart could not be changed.',
        'invalid' => 'Write a name, and a job title of 200 characters at most, and choose a manager of '
            . 'this chart who is not under this person.',
    ];

    private string $label = '';
    private bool $collapsible = false;
    private ?int $expandLevels = null;
    private bool $search = false;
    private bool $controls = false;
    private bool $selectable = false;
    private ?string $teamUrl = null;
    private ?string $team = null;
    private ?string $teamManager = null;
    private ?string $createUrl = null;
    private ?string $updateUrl = null;
    private string $updateMethod = 'PATCH';
    private ?string $deleteUrl = null;
    private string $deleteMethod = 'DELETE';
    private ?string $csrfToken = null;
    private string $csrfField = '_token';
    private string $csrfHeader = 'X-CSRF-TOKEN';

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
     * Names the chart: its region and its top list ("Company"). Required: render() throws a
     * LogicException without it.
     *
     * @param string $label The chart's name.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * A person. Each person reports to one manager ($parent), or to nobody at the top. A chart
     * needs one person at least: render() throws a LogicException without, or when someone reports to
     * an unknown person.
     *
     * @param string $id The person's id, unique in the chart: $parent names managers by it.
     * @param string $name Their name, shown and said.
     * @param string|null $title Their job title, under the name.
     * @param string|null $parent Their manager's id; null for someone at the top.
     * @param string|null $image A picture's URL (relative, http or https), in a round avatar; their
     *     initials without one.
     * @param string|null $url Makes their name a link: a relative, http or https URL.
     * @param int|null $teamSize With teamUrl(): how many people are under them when their team is
     *     not in the page yet; it is loaded when it is opened.
     * @throws InvalidArgumentException When $id is taken, $name is empty, or $teamSize is below 0.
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
     * People from rows (arrays, or objects with public properties), such as database rows. Each
     * argument names the row's field; empty fields count as none.
     *
     * @param iterable<array<string, mixed>|object> $rows The rows.
     * @param string $id The field holding the person's id ('id').
     * @param string $parent The field holding their manager's id ('parent_id'): empty or null at
     *     the top.
     * @param string $name The field holding their name ('name').
     * @param string $title The field holding their job title ('title').
     * @param string|null $image The field holding a picture's URL; null (the default) for none.
     * @param string|null $url The field holding a link; null (the default) for none.
     * @param string|null $teamSize The field holding the size of a team not in the page (see
     *     node()); null (the default) for none.
     * @throws InvalidArgumentException As node() does.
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
     * A button on each manager shows or hides their team. Needs JavaScript: without it, every
     * team shows.
     *
     * @param bool $collapsible True to add the buttons.
     */
    public function collapsible(bool $collapsible = true): self
    {
        $this->collapsible = $collapsible;

        return $this;
    }

    /**
     * How many levels are open at first. Makes sense with collapsible(), controls() or
     * teamUrl().
     *
     * @param int|null $levels 1 (the top people only) or more; null (the default) opens all.
     * @throws InvalidArgumentException When $levels is below 1.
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
     * A field that finds people in the page by name or job title: it highlights them, opens
     * their teams, and Enter goes from one to the next. Needs JavaScript.
     *
     * @param bool $search True to add the field.
     */
    public function search(bool $search = true): self
    {
        $this->search = $search;

        return $this;
    }

    /**
     * Buttons that show or hide every team, and on each manager a button that shows only their
     * team, with a path back to everyone. Needs JavaScript; makes the chart collapsible.
     *
     * @param bool $controls True to add them.
     */
    public function controls(bool $controls = true): self
    {
        $this->controls = $controls;
        $this->collapsible = $this->collapsible || $controls;

        return $this;
    }

    /**
     * Lets the user choose people: a click, or their name's button, sends a caelrik:select
     * event from the chart, with {id, name, title} in its detail. A person with a url keeps their
     * link.
     *
     * @param bool $selectable True to make people selectable.
     */
    public function selectable(bool $selectable = true): self
    {
        $this->selectable = $selectable;

        return $this;
    }

    /**
     * Loads a team the first time it is opened, for large organizations: give the people under
     * a manager with node(teamSize:) instead of the people themselves. The endpoint answers the team
     * as an org chart with the same id, made with team(). Without JavaScript, the button is a link to
     * the same address. Makes the chart collapsible.
     *
     * @param string|null $url Where a team is loaded from; {id} is replaced by the manager's id:
     *     '/people/{id}/team'. Null removes it.
     */
    public function teamUrl(?string $url): self
    {
        $this->teamUrl = $url === null ? null : Url::safe($url);
        $this->collapsible = $this->collapsible || $url !== null;

        return $this;
    }

    /**
     * Makes this chart the team of one person, as teamUrl()'s endpoint answers it: the people who
     * report to them are at the top.
     *
     * @param string|null $managerId The manager's id; null for a whole chart.
     * @param string|null $managerName Their name, shown as the manager in Change forms.
     */
    public function team(?string $managerId, ?string $managerName = null): self
    {
        $this->team = $managerId;
        $this->teamManager = $managerName;

        return $this;
    }

    /**
     * Adds an "Add a person" button, whose form is sent to this URL: a form-encoded POST with
     * `name`, `title`, `parent` (the manager's id, empty for the top) and the CSRF token. Read it
     * with newPerson(), then give the person an id.
     *
     * @param string|null $url Where a new person is sent; null removes the button.
     */
    public function createUrl(?string $url): self
    {
        $this->createUrl = $url;

        return $this;
    }

    /**
     * Makes people changeable: each person gets a Change button (a pencil) and its form, sent as
     * a form-encoded POST with `name`, `title`, `parent`, `_method` and the CSRF token. Read it with
     * personChange(); a new parent moves the person, with their team.
     *
     * @param string|null $url Where a change is sent; {id} is replaced by the person's id:
     *     '/people/{id}'. Null makes people read-only.
     * @param string $method PATCH (the default), PUT or POST, sent in `_method`.
     * @throws InvalidArgumentException When $method is another.
     */
    public function updateUrl(?string $url, string $method = 'PATCH'): self
    {
        $method = strtoupper($method);
        if (!in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            throw new InvalidArgumentException(sprintf('Changes are sent with POST, PUT or PATCH, not %s.', $method));
        }
        $this->updateUrl = $url;
        $this->updateMethod = $method;

        return $this;
    }

    /**
     * Adds a Remove button to each person's Change form. After a confirmation, it is sent to this
     * URL with `_method` and the CSRF token: remove the person; the people who reported to them then
     * report to their manager. render() throws a LogicException without updateUrl().
     *
     * @param string|null $url Where a removal is sent; {id} is replaced by the person's id.
     * @param string $method DELETE (the default) or POST.
     * @throws InvalidArgumentException When $method is another.
     */
    public function deleteUrl(?string $url, string $method = 'DELETE'): self
    {
        $method = strtoupper($method);
        if (!in_array($method, ['POST', 'DELETE'], true)) {
            throw new InvalidArgumentException(sprintf('Removals are sent with POST or DELETE, not %s.', $method));
        }
        $this->deleteUrl = $url;
        $this->deleteMethod = $method;

        return $this;
    }

    /**
     * Adds a CSRF token to the forms (a hidden field) and to the requests the script sends (a
     * header).
     *
     * @param string $token The token: csrf_token() in Laravel, the token manager's in Symfony.
     * @param string $field The hidden field's name: '_token' by default.
     * @param string $header The request header's name: 'X-CSRF-TOKEN' by default.
     */
    public function csrf(string $token, string $field = '_token', string $header = 'X-CSRF-TOKEN'): self
    {
        $this->csrfToken = $token;
        $this->csrfField = $field;
        $this->csrfHeader = $header;

        return $this;
    }

    /**
     * Reads and checks a Change form ($_POST, $request->all()...) against this chart's people:
     * a name, a job title of 200 characters at most, and a manager of this chart who is neither
     * the person ($id) nor someone under them.
     *
     * @param array<mixed> $input
     *
     * @throws InvalidPersonChange
     */
    public function personChange(array $input, string $id): PersonChange
    {
        [$name, $title, $parent] = $this->readPerson($input);
        if ($parent !== null && ($parent === $id || in_array($id, $this->managersOf($parent), true))) {
            throw new InvalidPersonChange($this->labels['invalid']);
        }

        return new PersonChange($name, $title, $parent);
    }

    /**
     * Reads and checks an Add a person form against this chart's people.
     *
     * @param array<mixed> $input
     *
     * @throws InvalidPersonChange
     */
    public function newPerson(array $input): NewPerson
    {
        [$name, $title, $parent] = $this->readPerson($input);

        return new NewPerson($name, $title, $parent);
    }

    /**
     * @param array<mixed> $input
     *
     * @return array{string, ?string, ?string}
     */
    private function readPerson(array $input): array
    {
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $title = $input['title'] ?? '';
        $parent = $input['parent'] ?? '';
        if (
            $name === '' || mb_strlen($name) > 200
            || !is_string($title) || mb_strlen(trim($title)) > 200
            || !is_string($parent) || ($parent !== '' && !$this->knows($parent))
        ) {
            throw new InvalidPersonChange($this->labels['invalid']);
        }

        return [$name, trim($title) === '' ? null : trim($title), $parent === '' ? null : $parent];
    }

    // A chart built without people (only to read a request) takes any id; a team's chart takes
    // its manager.
    private function knows(string $id): bool
    {
        if ($this->nodes === []) {
            return strlen($id) <= 200;
        }

        return isset($this->nodes[$id]) || ($this->team !== null && $id === $this->team);
    }

    /**
     * Someone's managers, the nearest first (the ones in this chart).
     *
     * @return list<string>
     */
    private function managersOf(string $id): array
    {
        $managers = [];
        $parent = $this->nodes[$id]['parent'] ?? null;
        while ($parent !== null && !in_array($parent, $managers, true)) {
            $managers[] = $parent;
            $parent = $this->nodes[$parent]['parent'] ?? null;
        }

        return $managers;
    }

    private function editable(): bool
    {
        return $this->createUrl !== null || $this->updateUrl !== null;
    }

    /**
     * Translates the chart's texts: teams ('team', 'teamOne'), search ('find', 'found'…), the
     * controls, the forms and their messages. OrgChart::LABELS lists every key with its English text;
     * {name}, {count} and {index} are filled in.
     *
     * @param array<string, string> $labels Text by key.
     * @throws InvalidArgumentException When a key is unknown.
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
        if ($this->editable()) {
            $options['editable'] = true;
            if ($this->csrfToken !== null) {
                $options['csrf'] = [
                    'field' => $this->csrfField,
                    'token' => $this->csrfToken,
                    'header' => $this->csrfHeader,
                ];
            }
        }
        if ($this->teamUrl !== null) {
            $options['teamUrl'] = $this->teamUrl;
        }
        if ($this->interactive()) {
            $options['labels'] = array_intersect_key($this->labels, array_flip([
                'team', 'teamOne', 'found', 'foundOne', 'foundNone', 'match', 'focus', 'focused',
                'everyone', 'loading', 'loadFailed',
                ...($this->editable() ? [
                    'nobody', 'remove', 'cancel', 'confirmRemove', 'added', 'changed', 'removed', 'failed',
                ] : []),
            ]));
        }

        return $options;
    }

    public function render(): string
    {
        if (trim($this->label) === '') {
            throw new LogicException(sprintf('Org chart "%s" needs a label.', $this->id));
        }
        if ($this->nodes === [] && $this->createUrl === null) {
            throw new LogicException(sprintf('Org chart "%s" has nobody.', $this->id));
        }
        if ($this->deleteUrl !== null && $this->updateUrl === null) {
            throw new LogicException(sprintf(
                'Org chart "%s" removes people from their Change forms: it needs updateUrl().',
                $this->id,
            ));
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
            . $this->forms()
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
        return $this->search || $this->controls || $this->selectable || $this->teamUrl !== null || $this->editable();
    }

    /**
     * The search field, and the buttons that show or hide every team: hidden without JavaScript.
     */
    private function tools(): string
    {
        if (!$this->search && !$this->controls && $this->createUrl === null) {
            return '';
        }
        $tools = '';
        if ($this->createUrl !== null) {
            $tools .= Html::tag('div', ['class' => 'caelrik-orgchart-edit'], Html::tag('button', [
                'type' => 'button',
                'class' => 'btn btn-sm btn-outline-secondary caelrik-action-button caelrik-orgchart-add',
                'popovertarget' => $this->id . '-add',
            ], Icon::beside(Icon::make('person-plus'), Html::escape($this->labels['add']))));
        }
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
            if ($this->updateUrl !== null) {
                $card .= Html::tag('button', [
                    'type' => 'button',
                    'class' => 'caelrik-orgchart-change',
                    'popovertarget' => $this->formId($id),
                    'aria-label' => strtr($this->labels['change'], ['{name}' => $node['name']]),
                ], Icon::make('pencil')->render());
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
     * The Add a person form and each person's Change form, in popovers: they work without
     * JavaScript. The script lists the managers again when a form opens.
     */
    private function forms(): string
    {
        if (!$this->editable()) {
            return '';
        }
        $forms = '';
        if ($this->createUrl !== null) {
            $popover = $this->id . '-add';
            $forms .= $this->popover($popover, $this->labels['add'], Html::tag('form', [
                'action' => $this->createUrl,
                'method' => 'post',
                'data-caelrik-orgchart-add' => true,
            ], $this->hidden('POST')
                . $this->personFields($popover, null, '', null, $this->team ?? '')
                . $this->submit($this->labels['add'])));
        }
        if ($this->updateUrl !== null) {
            foreach ($this->nodes as $id => $node) {
                $forms .= $this->changeForm((string) $id, $node);
            }
        }

        return Html::tag('div', ['class' => 'caelrik-orgchart-forms'], $forms);
    }

    /**
     * @param array{name: string, title: ?string, parent: ?string} $node
     */
    private function changeForm(string $id, array $node): string
    {
        $popover = $this->formId($id);
        $form = Html::tag('form', [
            'class' => 'caelrik-orgchart-change-form',
            'action' => str_replace('{id}', rawurlencode($id), (string) $this->updateUrl),
            'method' => 'post',
            'data-person' => $id,
        ], $this->hidden($this->updateMethod)
            . $this->personFields($popover, $id, $node['name'], $node['title'], $node['parent'] ?? '')
            . $this->submit($this->labels['save']));
        $remove = $this->deleteUrl === null ? '' : Html::tag('form', [
            'class' => 'caelrik-orgchart-remove',
            'action' => str_replace('{id}', rawurlencode($id), $this->deleteUrl),
            'method' => 'post',
            'data-person' => $id,
        ], $this->hidden($this->deleteMethod) . Html::tag(
            'button',
            ['type' => 'submit', 'class' => 'btn btn-outline-danger btn-sm caelrik-action-button'],
            Icon::beside(Icon::make('trash'), Html::escape($this->labels['remove']))
            . Html::tag('span', ['class' => 'visually-hidden'], Html::escape(
                ' ' . strtr($this->labels['removePerson'], ['{name}' => $node['name']]),
            )),
        ));

        return $this->popover($popover, strtr($this->labels['change'], ['{name}' => $node['name']]), $form . $remove);
    }

    private function popover(string $id, string $title, string $content): string
    {
        return Html::tag('div', [
            'id' => $id,
            'class' => 'caelrik-orgchart-form',
            'popover' => true,
            'role' => 'dialog',
            'aria-labelledby' => $id . '-heading',
        ], Html::tag('p', [
            'class' => 'caelrik-orgchart-form-title',
            'id' => $id . '-heading',
        ], Html::escape($title)) . $content);
    }

    /**
     * Name, job title and manager: everyone but the person and the people under them.
     */
    private function personFields(string $form, ?string $id, string $name, ?string $title, string $parent): string
    {
        $managers = ['' => $this->labels['nobody']];
        if ($this->team !== null) {
            $managers[$this->team] = $this->teamManager ?? $this->team;
        }
        foreach ($this->nodes as $other => $node) {
            $other = (string) $other;
            if ($id !== null && ($other === $id || in_array($id, $this->managersOf($other), true))) {
                continue;
            }
            $managers[$other] = $node['name'];
        }
        $options = '';
        foreach ($managers as $value => $text) {
            $options .= Html::tag('option', [
                'value' => (string) $value,
                'selected' => (string) $value === $parent,
            ], Html::escape($text));
        }

        return $this->input($form, 'name', $this->labels['personName'], $name, [
            'required' => true,
            'maxlength' => '200',
            'autocomplete' => 'off',
        ]) . $this->input($form, 'title', $this->labels['jobTitle'], $title ?? '', [
            'maxlength' => '200',
            'autocomplete' => 'off',
        ]) . Html::tag('div', ['class' => 'mb-3'], Html::tag(
            'label',
            ['class' => 'form-label small mb-1', 'for' => $form . '-parent'],
            Html::escape($this->labels['manager']),
        ) . Html::tag('select', [
            'class' => 'form-select form-select-sm',
            'id' => $form . '-parent',
            'name' => 'parent',
            'data-caelrik-orgchart-managers' => true,
        ], $options));
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function input(string $form, string $name, string $label, string $value, array $extra = []): string
    {
        return Html::tag('div', ['class' => 'mb-2'], Html::tag(
            'label',
            ['class' => 'form-label small mb-1', 'for' => $form . '-' . $name],
            Html::escape($label),
        ) . Html::tag('input', array_merge([
            'type' => 'text',
            'class' => 'form-control form-control-sm',
            'id' => $form . '-' . $name,
            'name' => $name,
            'value' => $value,
        ], $extra)));
    }

    private function submit(string $label): string
    {
        return Html::tag('button', ['type' => 'submit', 'class' => 'btn btn-primary btn-sm'], Html::escape($label));
    }

    /**
     * A form's hidden method (other than POST) and CSRF token.
     */
    private function hidden(string $method): string
    {
        $fields = $method === 'POST' ? '' : Html::tag('input', [
            'type' => 'hidden',
            'name' => '_method',
            'value' => $method,
        ]);
        if ($this->csrfToken !== null) {
            $fields .= Html::tag('input', [
                'type' => 'hidden',
                'name' => $this->csrfField,
                'value' => $this->csrfToken,
            ]);
        }

        return $fields;
    }

    private function formId(string $id): string
    {
        return $this->id . '-change-' . self::slug($id);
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
