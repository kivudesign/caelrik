<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use InvalidArgumentException;
use LogicException;
use Stringable;

/**
 * An application's navigation: links, and groups of links that open and close. The sidebar
 * of an AdminLayout (the Telerik Drawer), or a navigation anywhere.
 *
 * Groups are native disclosures (<details>): they open and close without JavaScript. The
 * link to the current page has aria-current="page"; when no link is the page itself, the
 * closest section (a link whose path starts the current one) has aria-current="true". A
 * group holding the current link starts open; remember() keeps the groups a person opened.
 * A group that does not close (collapsible: false) is a section with a heading.
 *
 *     Navigation::make('main')->label('Main')
 *         ->item('Dashboard', '/', icon: 'speedometer2')
 *         ->group('Members', icon: 'people', build: static fn (Navigation $group) => $group
 *             ->item('All members', '/members')
 *             ->item('Invitations', '/members/invitations', badge: '3'))
 *         ->current($_SERVER['REQUEST_URI']);
 */
final class Navigation extends Component
{
    private ?string $label = null;

    /** The colors of a link's badge: Bootstrap's. */
    public const BADGE_VARIANTS = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];

    /** The link's own attributes, set by item(): not in its $attributes. */
    private const OWN_ATTRIBUTES = ['class', 'href', 'aria-current', 'target', 'rel'];

    /** @var list<array{type: 'item', label: string, url: string, badge: ?string, icon: string|Stringable|null, badgeVariant: string, active: ?bool, newTab: bool, attributes: array<string, string|int|float|bool|null>}|array{type: 'group', label: string, nav: Navigation, icon: string|Stringable|null, collapsible: bool}> */
    private array $entries = [];

    /** Links and groups left out by visible: false. */
    private int $hidden = 0;

    private ?string $current = null;

    private bool $horizontal = false;

    private bool $remember = false;

    public static function name(): string
    {
        return 'navigation';
    }

    /**
     * The landmark's name ("Main"). Name each navigation when a page has more than one.
     *
     * @param string $label The name.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * A link. The one whose URL is current() is marked as the current page.
     *
     * @param string $label Its text.
     * @param string $url Its URL.
     * @param string|null $badge A short text after it: a count ('3'); null for none.
     * @param string|Stringable|null $icon Before the label: a Bootstrap icon's name ('house'), an Icon, HTML you
     *     trust, or null for none.
     * @param string $badgeVariant The badge's color: 'secondary' (grey), 'primary', 'success', 'danger',
     *     'warning', 'info', 'light' or 'dark'.
     * @param bool|null $active True to mark it as the current page whatever current() is, false never to
     *     mark it, null to match its URL with current().
     * @param bool $newTab True to open it in a new tab (target="_blank", rel="noopener noreferrer").
     * @param array<string, string|int|float|bool|null> $attributes More attributes on the link: data-…,
     *     hx-boost, wire:navigate. Not class, href, aria-current, target or rel.
     * @param bool $visible False to leave it out: a page the person may not open.
     * @throws InvalidArgumentException When the badge's color is unknown, or an attribute is the link's own.
     */
    public function item(
        string $label,
        string $url,
        ?string $badge = null,
        string|Stringable|null $icon = null,
        string $badgeVariant = 'secondary',
        ?bool $active = null,
        bool $newTab = false,
        array $attributes = [],
        bool $visible = true,
    ): self {
        if (!in_array($badgeVariant, self::BADGE_VARIANTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown badge color "%s". Available: %s.',
                $badgeVariant,
                implode(', ', self::BADGE_VARIANTS),
            ));
        }
        // HTML attribute names ignore case: HREF is href.
        $own = array_values(array_filter(
            array_keys($attributes),
            static fn (string $name): bool => in_array(strtolower($name), self::OWN_ATTRIBUTES, true),
        ));
        if ($own !== []) {
            throw new InvalidArgumentException(sprintf(
                'The link of "%s" sets %s itself: use item()\'s arguments.',
                $label,
                implode(', ', $own),
            ));
        }
        if (!$visible) {
            ++$this->hidden;

            return $this;
        }
        $this->entries[] = [
            'type' => 'item',
            'label' => $label,
            'url' => $url,
            'badge' => $badge,
            'icon' => $icon,
            'badgeVariant' => $badgeVariant,
            'active' => $active,
            'newTab' => $newTab,
            'attributes' => $attributes,
        ];

        return $this;
    }

    /**
     * A group of links that opens and closes: a section's pages. In a column, it is open when it
     * holds the current page; in a horizontal bar, it drops down when chosen.
     *
     * @param string $label Its name, the button that opens it.
     * @param callable(Navigation): mixed $build Adds its links: fn (Navigation $group) =>
     *     $group->item('Users', '/users')->item('Roles', '/roles').
     * @param string|Stringable|null $icon Before the label: a Bootstrap icon's name ('house'), an Icon, HTML you
     *     trust, or null for none.
     * @param bool $collapsible False for a section that does not close: its name is a heading over its
     *     links. A horizontal bar's groups always drop down.
     * @param bool $visible False to leave it out. A group whose links are all left out is not shown.
     */
    public function group(
        string $label,
        callable $build,
        string|Stringable|null $icon = null,
        bool $collapsible = true,
        bool $visible = true,
    ): self {
        if (!$visible) {
            ++$this->hidden;

            return $this;
        }
        $group = new self($this->id . '-' . (count($this->entries) + 1));
        $build($group);
        $this->entries[] = [
            'type' => 'group',
            'label' => $label,
            'nav' => $group,
            'icon' => $icon,
            'collapsible' => $collapsible,
        ];

        return $this;
    }

    /**
     * A bar of links across the page (a site's menu), its groups opening below their names,
     * instead of a column. With JavaScript, an open group closes with Escape, when another opens,
     * and when focus or a click leaves it.
     *
     * @param bool $horizontal True for a bar.
     */
    public function horizontal(bool $horizontal = true): self
    {
        $this->horizontal = $horizontal;

        return $this;
    }

    /**
     * The current page, whose link is marked (aria-current="page").
     *
     * @param string|null $url Its URL or path: $_SERVER['REQUEST_URI'], $request->getPathInfo().
     *     Its query is ignored.
     */
    public function current(?string $url): self
    {
        $this->current = $url === null ? null : self::path($url);

        return $this;
    }

    /**
     * Keeps the groups a person opens or closes, for their next pages (in the browser's
     * localStorage, under the navigation's id). A group holding the current page still opens.
     *
     * @param bool $remember True to keep them.
     */
    public function remember(bool $remember = true): self
    {
        $this->remember = $remember;

        return $this;
    }

    /**
     * The same navigation under another id: AdminLayout::topNavigation() shows it twice.
     *
     * @internal
     */
    public function copy(string $id): self
    {
        $copy = new self($id);
        $copy->label = $this->label;
        $copy->entries = $this->entries;
        $copy->hidden = $this->hidden;
        $copy->current = $this->current;
        $copy->horizontal = $this->horizontal;
        $copy->remember = $this->remember;

        return $copy;
    }

    public function toArray(): array
    {
        return array_filter(['horizontal' => $this->horizontal, 'remember' => $this->remember && !$this->horizontal]);
    }

    /**
     * The navigation's HTML; an empty string when every link was left out (visible: false).
     *
     * @throws LogicException When it has no links.
     */
    public function render(): string
    {
        if ($this->entries === [] && $this->hidden === 0) {
            throw new LogicException(sprintf('Navigation "%s" has no links.', $this->id));
        }
        if (!$this->hasLinks()) {
            return '';
        }
        [$exact, $section] = $this->match();

        return Html::tag(
            'nav',
            array_merge(
                $this->rootAttributes($this->horizontal ? ['caelrik-nav', 'caelrik-nav-horizontal'] : ['caelrik-nav']),
                ['aria-label' => $this->label],
            ),
            $this->renderList($exact, $section),
        );
    }

    /**
     * @return array{0: ?string, 1: ?string} The URL of the current page's link, and of the
     *     closest section when no link is the page.
     */
    private function match(): array
    {
        $forced = $this->forcedUrl();
        if ($forced !== null) {
            return [$forced, null];
        }
        if ($this->current === null) {
            return [null, null];
        }
        $urls = $this->urls(matching: true);
        foreach ($urls as $url) {
            if (self::path($url) === $this->current) {
                return [$url, null];
            }
        }
        $best = null;
        foreach ($urls as $url) {
            $path = rtrim(self::path($url), '/');
            $longer = $best === null || strlen($path) > strlen(rtrim(self::path($best), '/'));
            if ($path !== '' && $longer && str_starts_with($this->current, $path . '/')) {
                $best = $url;
            }
        }

        return [null, $best];
    }

    /**
     * @param bool $matching Only the links matched with current(): not those marked active: false.
     * @return list<string>
     */
    private function urls(bool $matching = false): array
    {
        $urls = [];
        foreach ($this->entries as $entry) {
            if ($entry['type'] === 'item') {
                if (!$matching || $entry['active'] !== false) {
                    $urls[] = $entry['url'];
                }
            } else {
                array_push($urls, ...$entry['nav']->urls($matching));
            }
        }

        return $urls;
    }

    /**
     * The URL of the first link marked active: true, in its groups too.
     */
    private function forcedUrl(): ?string
    {
        foreach ($this->entries as $entry) {
            $url = $entry['type'] === 'item'
                ? ($entry['active'] === true ? $entry['url'] : null)
                : $entry['nav']->forcedUrl();
            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Whether a link is left, in its groups too.
     */
    private function hasLinks(): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry['type'] === 'item' || $entry['nav']->hasLinks()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{label: string, icon: string|Stringable|null} $entry
     */
    private static function entryLabel(array $entry): string
    {
        return Icon::beside(Icon::from($entry['icon']), Html::escape($entry['label']));
    }

    /**
     * @param array<string, string|int|float|bool|null> $attributes The list's own.
     */
    private function renderList(?string $exact, ?string $section, array $attributes = []): string
    {
        $items = '';
        foreach ($this->entries as $entry) {
            if ($entry['type'] === 'item') {
                $current = match (true) {
                    $entry['active'] === false => null,
                    $exact !== null && $entry['url'] === $exact => 'page',
                    $section !== null && $entry['url'] === $section => 'true',
                    default => null,
                };
                $badge = $entry['badge'] === null ? '' : ' ' . Html::tag(
                    'span',
                    ['class' => 'badge rounded-pill text-bg-' . $entry['badgeVariant'] . ' caelrik-nav-badge'],
                    Html::escape($entry['badge']),
                );
                $items .= Html::tag('li', [], Html::tag('a', array_merge([
                    'class' => Html::classes(['caelrik-nav-link', $current !== null ? 'active' : null]),
                    'href' => $entry['url'],
                    'aria-current' => $current,
                    'target' => $entry['newTab'] ? '_blank' : null,
                    'rel' => $entry['newTab'] ? 'noopener noreferrer' : null,
                ], $entry['attributes']), Html::tag('span', [], self::entryLabel($entry)) . $badge));
                continue;
            }
            $group = $entry['nav'];
            if (!$group->hasLinks()) {
                continue;
            }
            if (!$entry['collapsible'] && !$this->horizontal) {
                // A section: a heading that names its list.
                $heading = $group->id . '-heading';
                $items .= Html::tag('li', ['class' => 'caelrik-nav-section'], Html::tag(
                    'span',
                    ['class' => 'caelrik-nav-heading', 'id' => $heading],
                    self::entryLabel($entry),
                ) . $group->renderList($exact, $section, ['aria-labelledby' => $heading]));
                continue;
            }
            // A column opens the group holding the current page; a bar's groups drop down on demand.
            $open = !$this->horizontal && in_array($exact ?? $section, $group->urls(), true);
            $items .= Html::tag('li', [], Html::tag(
                'details',
                ['class' => 'caelrik-nav-group', 'open' => $open],
                Html::tag('summary', ['class' => 'caelrik-nav-link'], Html::tag('span', [], self::entryLabel($entry)))
                . $group->renderList($exact, $section),
            ));
        }

        return Html::tag('ul', array_merge(['class' => 'caelrik-nav-list list-unstyled'], $attributes), $items);
    }

    private static function path(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '/';
        }

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
