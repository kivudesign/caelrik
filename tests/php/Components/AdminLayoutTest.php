<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Components;

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\AdminLayout;
use Caelrik\Ui\Components\Breadcrumb;
use Caelrik\Ui\Components\Navigation;
use Caelrik\Ui\Components\UserMenu;
use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class AdminLayoutTest extends TestCase
{
    private function navigation(?string $current): Navigation
    {
        return Navigation::make('main')->label('Main')
            ->item('Dashboard', '/')
            ->group('Members', static fn (Navigation $group) => $group
                ->item('All members', '/members')
                ->item('Invitations', '/members/invitations', badge: '3'))
            ->item('Settings', '/settings?tab=general')
            ->current($current);
    }

    public function testBreadcrumbEndsWithTheCurrentPage(): void
    {
        $html = Breadcrumb::make('crumbs')->label('You are here')
            ->item('Home', '/')->item('Members <all>', '/members')->item('Ada', '/members/1')
            ->render();

        self::assertStringContainsString('<nav id="crumbs" class="caelrik-breadcrumb" data-caelrik="breadcrumb"', $html);
        self::assertStringContainsString('aria-label="You are here"', $html);
        self::assertStringContainsString('<li class="breadcrumb-item"><a href="/members">Members &lt;all&gt;</a></li>', $html);
        self::assertStringContainsString('<li class="breadcrumb-item active" aria-current="page">Ada</li>', $html);
    }

    public function testNavigationMarksTheCurrentPageOrItsSection(): void
    {
        $exact = $this->navigation('/members/invitations?sort=name')->render();
        self::assertStringContainsString(
            '<a class="caelrik-nav-link active" href="/members/invitations" aria-current="page"><span>Invitations</span> '
            . '<span class="badge rounded-pill text-bg-secondary caelrik-nav-badge">3</span></a>',
            $exact,
        );
        self::assertSame(1, substr_count($exact, 'aria-current'));
        self::assertStringContainsString('<details class="caelrik-nav-group" open><summary class="caelrik-nav-link"><span>Members</span></summary>', $exact);

        // A page under a link is in its section; the longest matching link wins.
        $section = $this->navigation('/members/42/edit')->render();
        self::assertStringContainsString('href="/members" aria-current="true"', $section);
        self::assertStringNotContainsString('aria-current="page"', $section);

        // Settings' own query is ignored; the dashboard is only the dashboard.
        self::assertStringContainsString('href="/settings?tab=general" aria-current="page"', $this->navigation('/settings')->render());
        $home = $this->navigation('/reports')->render();
        self::assertStringNotContainsString('aria-current', $home);
        self::assertStringContainsString('<details class="caelrik-nav-group"><summary', $home);
    }

    public function testUserMenuIsADisclosureWithTheUsersLinksAndActions(): void
    {
        $html = UserMenu::make('account')->user('Ada Lovelace', 'ada@example.com', 'javascript:alert(1)')
            ->link('Profile', '/profile')
            ->divider()
            ->action(Action::request('logout', 'Sign out', '/logout')->csrf('t0k3n'))
            ->render();

        self::assertStringContainsString('<details id="account" class="caelrik-usermenu" data-caelrik="usermenu"', $html);
        self::assertStringContainsString(
            '<summary class="btn caelrik-usermenu-toggle"><span class="caelrik-usermenu-avatar caelrik-usermenu-initials" '
            . 'aria-hidden="true">AL</span><span class="caelrik-usermenu-name">Ada Lovelace</span></summary>',
            $html,
        );
        self::assertStringNotContainsString('javascript', $html);
        self::assertStringContainsString('<p class="caelrik-usermenu-detail">ada@example.com</p>', $html);
        self::assertStringContainsString('<a class="caelrik-usermenu-item" href="/profile">Profile</a>', $html);
        self::assertStringContainsString('action="/logout"', $html);
        self::assertStringNotContainsString('role="menu"', $html);

        $picture = UserMenu::make('a')->user('Grace', avatar: '/avatars/grace.png')->render();
        self::assertStringContainsString('<img class="caelrik-usermenu-avatar" src="/avatars/grace.png" alt="">', $picture);
    }

    public function testLayoutHasASkipLinkAnAppBarASidebarAndAMainLandmark(): void
    {
        $html = AdminLayout::make('app')
            ->brand('Acme <Inc>', '/')
            ->navigation($this->navigation('/'))
            ->userMenu(UserMenu::make('account')->user('Ada Lovelace'))
            ->breadcrumb(Breadcrumb::make()->item('Home'))
            ->title('Dashboard')
            ->appBar(Html::raw('<a class="btn" href="/help">Help</a>'), 'Plain <text>')
            ->content(Html::raw('<p>Hello.</p>'))
            ->render();

        self::assertStringStartsWith(
            '<a class="visually-hidden-focusable caelrik-skip-link" href="#app-main">Skip to main content</a>',
            $html,
        );
        self::assertStringContainsString('<a class="navbar-brand" href="/">Acme &lt;Inc&gt;</a>', $html);
        self::assertStringContainsString(
            'data-bs-toggle="offcanvas" data-bs-target="#app-sidebar" aria-controls="app-sidebar" aria-label="Open navigation"',
            $html,
        );
        self::assertStringContainsString('<aside class="caelrik-admin-sidebar offcanvas-lg offcanvas-start" id="app-sidebar"', $html);
        self::assertStringContainsString('<a class="btn" href="/help">Help</a>Plain &lt;text&gt;', $html);
        self::assertMatchesRegularExpression(
            '#<main class="caelrik-admin-main" id="app-main" tabindex="-1"><nav [^>]*caelrik-breadcrumb.*</nav>'
            . '<h1 class="caelrik-admin-title h3">Dashboard</h1><p>Hello.</p></main>#',
            $html,
        );
    }

    public function testALayoutWithoutNavigationHasNoMenuButton(): void
    {
        $html = AdminLayout::make('app')->brand('Acme')->content('Text <b>')->render();

        self::assertStringNotContainsString('offcanvas', $html);
        self::assertStringContainsString('<span class="navbar-brand mb-0 h1 fs-5">Acme</span>', $html);
        self::assertStringContainsString('Text &lt;b&gt;</main>', $html);
    }

    public function testTheBrandCanHaveALogo(): void
    {
        $html = AdminLayout::make('app')->brand('Acme', '/', logo: '/logo.svg')->render();

        self::assertStringContainsString(
            '<a class="navbar-brand" href="/"><img class="caelrik-appbar-logo" src="/logo.svg" alt="">Acme</a>',
            $html,
        );
    }

    public function testStartAndEndWriteTheLayoutAroundContentWrittenElsewhere(): void
    {
        $layout = AdminLayout::make('app')->brand('Acme', '/')->navigation($this->navigation('/'))->title('Members');
        $start = $layout->start();
        $end = $layout->end();

        self::assertStringEndsWith('<h1 class="caelrik-admin-title h3">Members</h1>', $start);
        self::assertSame('</main></div></div>', $end);
        self::assertSame($start . '<p>Hi</p>' . $end, $layout->content(Html::raw('<p>Hi</p>'))->render());
        self::assertSame(1, substr_count($start . $end, '<main'));
    }

    public function testTheBreakpointAndATopNavigation(): void
    {
        $html = AdminLayout::make('app')->breakpoint('xl')->topNavigation()
            ->navigation($this->navigation('/members'))
            ->render();

        self::assertStringContainsString('<div id="app" class="caelrik-admin caelrik-admin-xl"', $html);
        self::assertStringContainsString('class="btn caelrik-appbar-toggle d-xl-none"', $html);
        self::assertStringContainsString(
            '<div class="caelrik-appbar-nav d-none d-xl-flex"><nav id="main-bar" class="caelrik-nav caelrik-nav-horizontal" '
            . 'data-caelrik="navigation" data-caelrik-options="{&quot;horizontal&quot;:true}" aria-label="Main">',
            $html,
        );
        // The drawer is for small screens only; the bar's groups drop down, closed.
        self::assertStringContainsString('<aside class="caelrik-admin-sidebar offcanvas-xl offcanvas-start d-xl-none"', $html);
        self::assertStringContainsString('<nav id="main" class="caelrik-nav"', $html);
        self::assertSame(2, substr_count($html, 'href="/members" aria-current="page"'));
        self::assertSame(1, substr_count($html, '<details class="caelrik-nav-group" open>'));

        $default = AdminLayout::make('app')->navigation($this->navigation('/'))->render();
        self::assertStringContainsString('class="caelrik-admin caelrik-admin-lg"', $default);
        self::assertStringNotContainsString('caelrik-appbar-nav', $default);
    }

    public function testATopNavigationLeavesTheRestOfTheSidebarBesideTheContent(): void
    {
        $html = AdminLayout::make('app')->breakpoint('xl')->topNavigation()
            ->navigation($this->navigation('/members'))
            ->addNavigation(Navigation::make('help')->label('Help')->item('Docs', '/docs'))
            ->sidebarFooter('v1.2')
            ->render();

        // The sidebar stays on wide screens, for the help and the footer; the first navigation
        // in it is only the drawer's, on small screens (the bar shows it on wide ones).
        self::assertStringContainsString('<aside class="caelrik-admin-sidebar offcanvas-xl offcanvas-start" id="app-sidebar"', $html);
        self::assertStringContainsString('<div class="d-xl-none"><nav id="main" class="caelrik-nav"', $html);
        self::assertStringContainsString('<nav id="help" class="caelrik-nav"', $html);
        self::assertStringContainsString('<div class="caelrik-admin-sidebar-footer">v1.2</div>', $html);
        self::assertStringContainsString('<nav id="main-bar"', $html);
    }

    public function testNoEmptyTitleAndNoMenuForANavigationWithNoLinkLeft(): void
    {
        $html = AdminLayout::make('app')->title('  ')
            ->navigation(Navigation::make('main')->label('Main')->item('Roles', '/roles', visible: false))
            ->render();

        self::assertStringNotContainsString('<h1', $html);
        self::assertStringNotContainsString('caelrik-appbar-toggle', $html);
        self::assertStringNotContainsString('<aside', $html);
        self::assertStringContainsString('<main class="caelrik-admin-main"', $html);
    }

    public function testPlacesForMoreContent(): void
    {
        $html = AdminLayout::make('app')
            ->brand('Acme', '/')
            ->appBarStart('Team <A>')
            ->navigation($this->navigation('/'))
            ->addNavigation(Navigation::make('help')->label('Help')->item('Guide', '/guide'))
            ->sidebarHeader(Html::raw('<b>Team</b>'))
            ->sidebarFooter('v1 <beta>')
            ->title('Members')
            ->description('Everyone <here>.')
            ->actions(Html::raw('<a class="btn" href="/members/new">New</a>'))
            ->footer('© Acme')
            ->content('Body')
            ->render();

        self::assertStringContainsString(
            '<a class="navbar-brand" href="/">Acme</a><div class="caelrik-appbar-start d-flex align-items-center gap-2">Team &lt;A&gt;</div>',
            $html,
        );
        self::assertMatchesRegularExpression(
            '#<div class="offcanvas-body"><div class="caelrik-admin-sidebar-content"><div class="caelrik-admin-sidebar-header">'
            . '<b>Team</b></div><nav id="main" .*</nav><nav id="help" .*</nav>'
            . '<div class="caelrik-admin-sidebar-footer">v1 &lt;beta&gt;</div></div></div></aside>#',
            $html,
        );
        self::assertStringContainsString(
            '<div class="caelrik-admin-header"><div class="caelrik-admin-heading"><h1 class="caelrik-admin-title h3">Members</h1>'
            . '<p class="caelrik-admin-description">Everyone &lt;here&gt;.</p></div>'
            . '<div class="caelrik-admin-actions"><a class="btn" href="/members/new">New</a></div></div>Body</main></div>'
            . '<footer class="caelrik-admin-footer">© Acme</footer></div>',
            $html,
        );

        // navigation() replaces the navigations; one alone is not wrapped.
        $one = AdminLayout::make('app')->addNavigation(Navigation::make('a')->item('A', '/a'))
            ->navigation(Navigation::make('b')->item('B', '/b'))->render();
        self::assertStringNotContainsString('id="a"', $one);
        self::assertStringContainsString('<div class="offcanvas-body"><nav id="b"', $one);
    }

    public function testNavigationLinksWithOptions(): void
    {
        $html = Navigation::make('n')->label('Main')
            ->item('Inbox', '/inbox', badge: '9', badgeVariant: 'danger', attributes: ['data-turbo' => 'false', 'wire:navigate' => true])
            ->item('Docs', 'https://example.com', newTab: true)
            ->item('Secret', '/secret', visible: false)
            ->item('Home', '/', active: false)
            ->item('Reports', '/reports/2026', active: true)
            ->group('Hidden', static fn (Navigation $group) => $group->item('X', '/x'), visible: false)
            ->group('Empty', static fn (Navigation $group) => $group->item('Y', '/y', visible: false))
            ->current('/')
            ->render();

        self::assertStringContainsString(
            '<a class="caelrik-nav-link" href="/inbox" data-turbo="false" wire:navigate><span>Inbox</span> '
            . '<span class="badge rounded-pill text-bg-danger caelrik-nav-badge">9</span></a>',
            $html,
        );
        self::assertStringContainsString('href="https://example.com" target="_blank" rel="noopener noreferrer"', $html);
        self::assertStringContainsString('<a class="caelrik-nav-link" href="/"><span>Home</span></a>', $html);
        self::assertStringContainsString('href="/reports/2026" aria-current="page"', $html);
        self::assertSame(1, substr_count($html, 'aria-current'));
        foreach (['Secret', 'Hidden', 'Empty'] as $hidden) {
            self::assertStringNotContainsString($hidden, $html);
        }

        // Every link left out: nothing to show.
        self::assertSame('', Navigation::make('n')->item('Secret', '/secret', visible: false)->render());
    }

    public function testASectionHasAHeadingAndRememberedGroups(): void
    {
        $navigation = Navigation::make('n')->label('Main')->remember()
            ->group('Admin', static fn (Navigation $group) => $group->item('Users', '/users'), collapsible: false)
            ->current('/users');
        $html = $navigation->render();

        self::assertStringContainsString('data-caelrik-options="{&quot;remember&quot;:true}"', $html);
        self::assertStringContainsString(
            '<li class="caelrik-nav-section"><span class="caelrik-nav-heading" id="n-1-heading">Admin</span>'
            . '<ul class="caelrik-nav-list list-unstyled" aria-labelledby="n-1-heading"><li><a class="caelrik-nav-link active" '
            . 'href="/users" aria-current="page"><span>Users</span></a></li></ul></li>',
            $html,
        );

        // A bar's groups drop down, sections too; a bar does not remember them.
        $bar = $navigation->horizontal()->render();
        self::assertStringContainsString('<details class="caelrik-nav-group"><summary class="caelrik-nav-link"><span>Admin</span>', $bar);
        self::assertStringContainsString('data-caelrik-options="{&quot;horizontal&quot;:true}"', $bar);
    }

    public function testRejectsBadConfiguration(): void
    {
        foreach (
            [
                static fn () => AdminLayout::make('app')->breakpoint('xs'),
                static fn () => Navigation::make('n')->item('A', '/a', badgeVariant: 'pink'),
                static fn () => Navigation::make('n')->item('A', '/a', attributes: ['href' => '/b']),
                static fn () => Navigation::make('n')->item('A', '/a', attributes: ['HREF' => '/b']),
            ] as $bad
        ) {
            try {
                $bad();
                self::fail('A bad option was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        try {
            AdminLayout::make('app')->labels(['nope' => 'x']);
            self::fail('An unknown label was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        try {
            Navigation::make('n')->render();
            self::fail('An empty navigation was rendered.');
        } catch (LogicException) {
            self::addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        UserMenu::make('u')->render();
    }
}
