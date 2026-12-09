<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use InvalidArgumentException;
use Stringable;

/**
 * Bootstrap tabs following the WAI-ARIA tabs pattern (tablist, tab, tabpanel). Bootstrap's
 * JS switches panels and handles arrow-key navigation.
 *
 * Looks: tabs, pills or underline; across the width (fill(), justified()) or aligned
 * (align()); or vertical(), the tabs in a column beside their panels.
 *
 *     Tabs::make('settings')->label('Settings')->style('pills')->vertical()
 *         ->tab('profile', 'Profile', $profile)->tab('security', 'Security', $security);
 *
 * Content: a string is escaped text; a Stringable (e.g. a Grid, or Html::raw()) is HTML.
 */
final class Tabs extends Component
{
    private const STYLES = ['tabs', 'pills', 'underline'];

    private const ALIGNMENTS = ['start', 'center', 'end'];

    /** @var array<string, array{label: string, content: string|Stringable, icon: string|Stringable|null}> */
    private array $tabs = [];

    private ?string $active = null;

    private string $style = 'tabs';

    private bool $fill = false;

    private bool $justified = false;

    private string $align = 'start';

    private bool $vertical = false;

    private bool $rememberInHash = false;

    private string $label = '';

    public static function name(): string
    {
        return 'tabs';
    }

    /**
     * A tab and its panel. Tabs needs one at least: render() throws an InvalidArgumentException
     * without.
     *
     * @param string $id The tab's id: a letter, then letters, digits, - and _; unique. It is the
     *     panel's id, and the URL hash with rememberInHash().
     * @param string $label The tab's text.
     * @param string|Stringable $content The panel: a text (escaped), or a component, Html::raw().
     * @param string|Stringable|null $icon Before the label: a Bootstrap icon's name ('house'), an Icon, HTML you
     *     trust, or null for none.
     * @throws InvalidArgumentException When $id is invalid or taken.
     */
    public function tab(
        string $id,
        string $label,
        string|Stringable $content,
        string|Stringable|null $icon = null,
    ): self {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $id) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid tab id "%s".', $id));
        }

        if (isset($this->tabs[$id])) {
            throw new InvalidArgumentException(sprintf('Duplicate tab id "%s".', $id));
        }

        $this->tabs[$id] = ['label' => $label, 'content' => $content, 'icon' => $icon];

        return $this;
    }

    /**
     * The tab selected first; the first one by default.
     *
     * @param string $id Its id. render() throws an InvalidArgumentException when no tab has it.
     */
    public function active(string $id): self
    {
        $this->active = $id;

        return $this;
    }

    /**
     * The tabs' look.
     *
     * @param string $style tabs (the default), pills or underline.
     * @throws InvalidArgumentException When $style is another.
     */
    public function style(string $style): self
    {
        if (!in_array($style, self::STYLES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown tab style "%s". Supported: %s.',
                $style,
                implode(', ', self::STYLES),
            ));
        }

        $this->style = $style;

        return $this;
    }

    /**
     * The tabs share the full width, each as wide as its label needs.
     *
     * @param bool $fill True to fill the width.
     */
    public function fill(bool $fill = true): self
    {
        $this->fill = $fill;
        $this->justified = $this->justified && !$fill;

        return $this;
    }

    /**
     * The tabs share the full width, all as wide as each other.
     *
     * @param bool $justified True to justify them.
     */
    public function justified(bool $justified = true): self
    {
        $this->justified = $justified;
        $this->fill = $this->fill && !$justified;

        return $this;
    }

    /**
     * Where the tabs sit in their row. Vertical tabs, and tabs across the width, have no
     * alignment.
     *
     * @param string $align start (the default), center or end.
     * @throws InvalidArgumentException When $align is another.
     */
    public function align(string $align): self
    {
        if (!in_array($align, self::ALIGNMENTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown tab alignment "%s". Supported: %s.',
                $align,
                implode(', ', self::ALIGNMENTS),
            ));
        }

        $this->align = $align;

        return $this;
    }

    /**
     * The tabs in a column beside their panels: the arrow keys Up and Down move between them too.
     * Where there is no room beside the column, the panels go under it.
     *
     * @param bool $vertical True for a column.
     */
    public function vertical(bool $vertical = true): self
    {
        $this->vertical = $vertical;

        return $this;
    }

    /**
     * Keeps the selected tab in the URL hash (#security), so links and reloads open it.
     *
     * @param bool $remember True to keep it.
     */
    public function rememberInHash(bool $remember = true): self
    {
        $this->rememberInHash = $remember;

        return $this;
    }

    /**
     * The tab list's accessible name ("Account settings").
     *
     * @param string $label The name.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function toArray(): array
    {
        return $this->rememberInHash ? ['rememberInHash' => true] : [];
    }

    public function render(): string
    {
        if ($this->tabs === []) {
            throw new InvalidArgumentException(sprintf('Tabs "%s" has no tabs.', $this->id));
        }

        $active = $this->active ?? array_key_first($this->tabs);
        if (!isset($this->tabs[$active])) {
            throw new InvalidArgumentException(sprintf('Unknown active tab "%s".', $active));
        }

        $buttons = '';
        $panels = '';

        foreach ($this->tabs as $id => $tab) {
            $isActive = $id === $active;
            $tabId = $this->id . '-' . $id . '-tab';
            $panelId = $this->id . '-' . $id;

            $button = Html::tag('button', [
                'type' => 'button',
                'class' => Html::classes([
                    'nav-link',
                    $this->fill || $this->vertical ? 'w-100' : null,
                    $isActive ? 'active' : null,
                ]),
                'id' => $tabId,
                'data-bs-toggle' => 'tab',
                'data-bs-target' => '#' . $panelId,
                'data-caelrik-tab' => $id,
                'role' => 'tab',
                'aria-controls' => $panelId,
                'aria-selected' => $isActive ? 'true' : 'false',
                // Only the selected tab is in the Tab order; arrow keys move between tabs.
                'tabindex' => $isActive ? null : '-1',
            ], Icon::beside(Icon::from($tab['icon']), Html::escape($tab['label'])));

            $buttons .= Html::tag('li', [
                'class' => Html::classes(['nav-item', $this->fill && !$this->vertical ? 'flex-fill' : null]),
                'role' => 'presentation',
            ], $button);

            $panels .= Html::tag('div', [
                'class' => Html::classes(['tab-pane', 'fade', $isActive ? 'show active' : null]),
                'id' => $panelId,
                'role' => 'tabpanel',
                'aria-labelledby' => $tabId,
                'tabindex' => '0',
            ], Html::content($tab['content']));
        }

        $across = $this->fill || $this->justified;
        $list = Html::tag('ul', [
            'class' => Html::classes([
                'nav',
                'nav-' . $this->style,
                $this->vertical ? 'flex-column' : 'mb-3',
                $this->justified && !$this->vertical ? 'nav-justified' : null,
                !$this->vertical && !$across && $this->align !== 'start' ? 'justify-content-' . $this->align : null,
            ]),
            'role' => 'tablist',
            'aria-label' => $this->label === '' ? null : $this->label,
            'aria-orientation' => $this->vertical ? 'vertical' : null,
        ], $buttons);

        return Html::tag(
            'div',
            $this->rootAttributes(['caelrik-tabs', $this->vertical ? 'caelrik-tabs-vertical' : null]),
            $list . Html::tag('div', ['class' => 'tab-content'], $panels),
        );
    }
}
