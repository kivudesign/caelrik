<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use Stringable;

/**
 * The frame of an admin screen: a skip link, an app bar (brand, your items, the user
 * menu), a sidebar with the navigation, and the main content with its breadcrumb and title.
 *
 * On large screens the sidebar stays beside the content; on small ones it is a panel
 * (Bootstrap's offcanvas, a dialog) opened by the app bar's menu button. Without JavaScript,
 * the sidebar is simply shown above the content.
 *
 *     echo AdminLayout::make('app')
 *         ->brand('Acme', '/')
 *         ->navigation(Navigation::make('main')->label('Main')->item('Dashboard', '/')->current($path))
 *         ->userMenu(UserMenu::make('account')->user('Ada Lovelace')->link('Profile', '/profile'))
 *         ->breadcrumb(Breadcrumb::make()->item('Home', '/')->item('Dashboard'))
 *         ->title('Dashboard')
 *         ->content(Html::raw($page));
 *
 * In a template, start() and end() write the layout around the page instead of content():
 * the Blade component <x-caelrik-admin-layout :layout="$layout"> and the Twig functions
 * caelrik_layout_start() and caelrik_layout_end() use them.
 */
final class AdminLayout extends Component
{
    public const LABELS = [
        'skip' => 'Skip to main content',
        'openNavigation' => 'Open navigation',
        'navigation' => 'Navigation',
        'close' => 'Close',
    ];

    /** The breakpoints at which the sidebar can stay beside the content: Bootstrap's. */
    public const BREAKPOINTS = ['sm', 'md', 'lg', 'xl', 'xxl'];

    private string $brand = '';
    private ?string $brandUrl = null;
    private ?string $brandLogo = null;

    /** @var list<Navigation> */
    private array $navigations = [];

    private ?UserMenu $userMenu = null;
    private ?Breadcrumb $breadcrumb = null;
    private ?string $title = null;
    private ?string $description = null;
    private string $breakpoint = 'lg';
    private bool $topNavigation = false;

    /** @var list<string|Stringable> */
    private array $appBarItems = [];

    /** @var list<string|Stringable> */
    private array $appBarStartItems = [];

    /** @var list<string|Stringable> */
    private array $actions = [];

    private string|Stringable $sidebarHeader = '';
    private string|Stringable $sidebarFooter = '';
    private string|Stringable $footer = '';
    private string|Stringable $content = '';

    /** @var array<string, string> */
    private array $labels = self::LABELS;

    public static function name(): string
    {
        return 'adminlayout';
    }

    /**
     * The application's name in the app bar, after its logo. The name says what the logo is, so
     * the image has an empty alternative text. Its height is --caelrik-appbar-logo-height (2rem).
     *
     * @param string $name The application's name.
     * @param string|null $url Where it links to (the home page); null for no link.
     * @param string|null $logo An image's URL (an SVG, a PNG); null for none.
     */
    public function brand(string $name, ?string $url = null, ?string $logo = null): self
    {
        $this->brand = $name;
        $this->brandUrl = $url;
        $this->brandLogo = $logo;

        return $this;
    }

    /**
     * The side navigation: a column of links on wide screens, a drawer opened from the app bar
     * on small ones. It replaces the navigations given before; addNavigation() adds one.
     *
     * @param Navigation|null $navigation The navigation; null for none.
     */
    public function navigation(?Navigation $navigation): self
    {
        $this->navigations = $navigation === null ? [] : [$navigation];

        return $this;
    }

    /**
     * One more navigation in the sidebar, under the others: a second menu (Help, Settings). Name
     * each with Navigation::label().
     *
     * @param Navigation $navigation The navigation.
     */
    public function addNavigation(Navigation $navigation): self
    {
        $this->navigations[] = $navigation;

        return $this;
    }

    /**
     * The navigation as a bar in the app bar on wide screens, instead of a sidebar; on small
     * screens it is still the drawer opened by the menu button. Its groups drop down
     * (Navigation::horizontal()). With several navigations, the first one is the bar; the
     * others, and the sidebar's header and footer, stay in the sidebar.
     *
     * @param bool $top True for a bar in the app bar.
     */
    public function topNavigation(bool $top = true): self
    {
        $this->topNavigation = $top;

        return $this;
    }

    /**
     * From which screen width the sidebar stays beside the content (or the top navigation shows
     * in the app bar): one of Bootstrap's breakpoints, 'lg' (992px) by default.
     *
     * @param string $breakpoint 'sm', 'md', 'lg', 'xl' or 'xxl'.
     * @throws InvalidArgumentException When the breakpoint is unknown.
     */
    public function breakpoint(string $breakpoint): self
    {
        if (!in_array($breakpoint, self::BREAKPOINTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown breakpoint "%s". Available: %s.',
                $breakpoint,
                implode(', ', self::BREAKPOINTS),
            ));
        }
        $this->breakpoint = $breakpoint;

        return $this;
    }

    /**
     * The signed-in user's menu, at the end of the app bar.
     *
     * @param UserMenu|null $userMenu The menu; null for none.
     */
    public function userMenu(?UserMenu $userMenu): self
    {
        $this->userMenu = $userMenu;

        return $this;
    }

    /**
     * The trail of pages above the title.
     *
     * @param Breadcrumb|null $breadcrumb The trail; null for none.
     */
    public function breadcrumb(?Breadcrumb $breadcrumb): self
    {
        $this->breadcrumb = $breadcrumb;

        return $this;
    }

    /**
     * The page's heading (h1), under the breadcrumb.
     *
     * @param string|null $title The heading; null for none.
     */
    public function title(?string $title): self
    {
        // An empty title would be an empty heading: none.
        $this->title = $title === null || trim($title) === '' ? null : $title;

        return $this;
    }

    /**
     * A sentence under the title: what the page is for.
     *
     * @param string|null $description The text; null for none.
     */
    public function description(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * The page's actions, at the end of the title's line: a New button, a Toolbar, an Action.
     *
     * @param string|Stringable ...$actions Components, or Html::raw(); a string is escaped text.
     */
    public function actions(string|Stringable ...$actions): self
    {
        array_push($this->actions, ...$actions);

        return $this;
    }

    /**
     * More in the app bar, before the user menu: a search field, a notifications button.
     *
     * @param string|Stringable ...$items Components, or Html::raw(); a string is escaped text.
     */
    public function appBar(string|Stringable ...$items): self
    {
        array_push($this->appBarItems, ...$items);

        return $this;
    }

    /**
     * More in the app bar, after the brand: a team or project switcher, a search field.
     *
     * @param string|Stringable ...$items Components, or Html::raw(); a string is escaped text.
     */
    public function appBarStart(string|Stringable ...$items): self
    {
        array_push($this->appBarStartItems, ...$items);

        return $this;
    }

    /**
     * Above the navigation in the sidebar: a team switcher, a search field.
     *
     * @param string|Stringable $content Components, or Html::raw(); a string is escaped text.
     */
    public function sidebarHeader(string|Stringable $content): self
    {
        $this->sidebarHeader = $content;

        return $this;
    }

    /**
     * Under the navigation in the sidebar: the version, a help link.
     *
     * @param string|Stringable $content Components, or Html::raw(); a string is escaped text.
     */
    public function sidebarFooter(string|Stringable $content): self
    {
        $this->sidebarFooter = $content;

        return $this;
    }

    /**
     * The page's footer, under the content and the sidebar: a copyright, links.
     *
     * @param string|Stringable $content Components, or Html::raw(); a string is escaped text.
     */
    public function footer(string|Stringable $content): self
    {
        $this->footer = $content;

        return $this;
    }

    /**
     * The page's content, in the main landmark. In a template, write the content between start()
     * and end() instead.
     *
     * @param string|Stringable $content Components, or Html::raw(); a string is escaped text.
     */
    public function content(string|Stringable $content): self
    {
        $this->content = $content;

        return $this;
    }

    /**
     * Translates the layout's texts.
     *
     * @param array<string, string> $labels 'skip' ("Skip to main content"), 'openNavigation' (the
     *     drawer's button), 'navigation' (the drawer's name) and 'close'.
     * @throws InvalidArgumentException When a key is unknown.
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!array_key_exists($key, self::LABELS)) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown layout label "%s". Available: %s.',
                    $key,
                    implode(', ', array_keys(self::LABELS)),
                ));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    public function toArray(): array
    {
        return [];
    }

    public function render(): string
    {
        return $this->start() . Html::content($this->content) . $this->end();
    }

    /**
     * The layout's HTML before the page's content: the skip link, the app bar, the sidebar, and
     * the main landmark opened, with its breadcrumb and title. Write the content after it, then
     * end(). content() is not used.
     */
    public function start(): string
    {
        $main = $this->id . '-main';
        $sidebar = $this->id . '-sidebar';
        $bp = $this->breakpoint;
        // A navigation whose links are all left out (visible: false) renders nothing: without
        // any left, the layout has no menu button and no sidebar.
        $navigations = array_values(array_filter(
            array_map(static fn (Navigation $navigation): string => $navigation->render(), $this->navigations),
            static fn (string $html): bool => $html !== '',
        ));
        $top = $this->topNavigation && $navigations !== [] && $this->navigations[0]->render() !== '';

        $skip = Html::tag(
            'a',
            ['class' => 'visually-hidden-focusable caelrik-skip-link', 'href' => '#' . $main],
            Html::escape($this->labels['skip']),
        );

        $toggle = $navigations === [] ? '' : Html::tag('button', [
            'type' => 'button',
            'class' => 'btn caelrik-appbar-toggle d-' . $bp . '-none',
            'data-bs-toggle' => 'offcanvas',
            'data-bs-target' => '#' . $sidebar,
            'aria-controls' => $sidebar,
            'aria-label' => $this->labels['openNavigation'],
        ], Html::tag('span', ['class' => 'navbar-toggler-icon', 'aria-hidden' => 'true'], ''));
        $brandName = ($this->brandLogo === null ? '' : Html::tag('img', [
            'class' => 'caelrik-appbar-logo',
            'src' => $this->brandLogo,
            'alt' => '',
        ])) . Html::escape($this->brand);
        $brand = $this->brand === '' ? '' : ($this->brandUrl === null
            ? Html::tag('span', ['class' => 'navbar-brand mb-0 h1 fs-5'], $brandName)
            : Html::tag('a', ['class' => 'navbar-brand', 'href' => $this->brandUrl], $brandName));

        $start = '';
        if ($top) {
            $bar = $this->navigations[0]->copy($this->navigations[0]->getId() . '-bar')->horizontal();
            $start .= Html::tag('div', ['class' => 'caelrik-appbar-nav d-none d-' . $bp . '-flex'], $bar->render());
        }
        if ($this->appBarStartItems !== []) {
            $start .= Html::tag(
                'div',
                ['class' => 'caelrik-appbar-start d-flex align-items-center gap-2'],
                self::all($this->appBarStartItems),
            );
        }
        $end = self::all($this->appBarItems) . ($this->userMenu?->render() ?? '');
        $appBar = Html::tag('header', ['class' => 'caelrik-appbar navbar border-bottom bg-body'], Html::tag(
            'div',
            ['class' => 'container-fluid gap-2'],
            $toggle . $brand . $start . Html::tag(
                'div',
                ['class' => 'caelrik-appbar-end ms-auto d-flex align-items-center gap-2'],
                $end,
            ),
        ));

        return $skip
            . '<div' . Html::attributes($this->rootAttributes(['caelrik-admin', 'caelrik-admin-' . $bp])) . '>'
            . $appBar
            . '<div class="caelrik-admin-body">'
            . $this->sidebar($sidebar, $navigations, $top)
            . '<main class="caelrik-admin-main" id="' . Html::escape($main) . '" tabindex="-1">'
            . ($this->breadcrumb?->render() ?? '')
            . $this->header();
    }

    /**
     * The layout's HTML after the page's content: the main landmark, the layout's body and its
     * root closed, with the footer between them.
     */
    public function end(): string
    {
        $footer = Html::content($this->footer);

        return '</main></div>'
            . ($footer === '' ? '' : Html::tag('footer', ['class' => 'caelrik-admin-footer'], $footer))
            . '</div>';
    }

    /**
     * Items one after the other: a string is escaped text.
     *
     * @param list<string|Stringable> $items
     */
    private static function all(array $items): string
    {
        $html = '';
        foreach ($items as $item) {
            $html .= Html::content($item);
        }

        return $html;
    }

    /**
     * @param list<string> $navigations The navigations' HTML, those with links.
     * @param bool $top Whether the first one is also the app bar's top navigation.
     */
    private function sidebar(string $sidebar, array $navigations, bool $top): string
    {
        if ($navigations === []) {
            return '';
        }
        $title = $sidebar . '-title';
        $header = Html::content($this->sidebarHeader);
        $footer = Html::content($this->sidebarFooter);
        // With a top navigation, the first one is in the app bar on wide screens: in the sidebar,
        // it is only the drawer's, on small ones. What else the sidebar holds stays beside the
        // content.
        $more = $header !== '' || $footer !== '' || count($navigations) > 1;
        $body = '';
        foreach ($navigations as $index => $navigation) {
            $body .= $top && $index === 0 && $more
                ? Html::tag('div', ['class' => 'd-' . $this->breakpoint . '-none'], $navigation)
                : $navigation;
        }
        // More than one navigation: a column, so the parts stack (Bootstrap's offcanvas body is a
        // row on wide screens).
        if ($more) {
            $body = Html::tag(
                'div',
                ['class' => 'caelrik-admin-sidebar-content'],
                ($header === '' ? '' : Html::tag('div', ['class' => 'caelrik-admin-sidebar-header'], $header))
                    . $body
                    . ($footer === '' ? '' : Html::tag('div', ['class' => 'caelrik-admin-sidebar-footer'], $footer)),
            );
        }

        return Html::tag('aside', [
            'class' => Html::classes([
                'caelrik-admin-sidebar',
                'offcanvas-' . $this->breakpoint,
                'offcanvas-start',
                // With a top navigation and nothing more, the drawer is only for small screens.
                $top && !$more ? 'd-' . $this->breakpoint . '-none' : null,
            ]),
            'id' => $sidebar,
            'tabindex' => '-1',
            'aria-labelledby' => $title,
        ], Html::tag('div', ['class' => 'offcanvas-header d-' . $this->breakpoint . '-none'], Html::tag(
            'h2',
            ['class' => 'offcanvas-title fs-5', 'id' => $title],
            Html::escape($this->labels['navigation']),
        ) . Html::tag('button', [
            'type' => 'button',
            'class' => 'btn-close',
            'data-bs-dismiss' => 'offcanvas',
            'data-bs-target' => '#' . $sidebar,
            'aria-label' => $this->labels['close'],
        ], '')) . Html::tag('div', ['class' => 'offcanvas-body'], $body));
    }

    /**
     * The title; with a description or actions, a header holding them.
     */
    private function header(): string
    {
        $heading = $this->title === null
            ? ''
            : Html::tag('h1', ['class' => 'caelrik-admin-title h3'], Html::escape($this->title));
        if ($this->description === null && $this->actions === []) {
            return $heading;
        }
        $text = $heading . ($this->description === null ? '' : Html::tag(
            'p',
            ['class' => 'caelrik-admin-description'],
            Html::escape($this->description),
        ));
        $actions = $this->actions === []
            ? ''
            : Html::tag('div', ['class' => 'caelrik-admin-actions'], self::all($this->actions));

        return Html::tag(
            'div',
            ['class' => 'caelrik-admin-header'],
            Html::tag('div', ['class' => 'caelrik-admin-heading'], $text) . $actions,
        );
    }
}
