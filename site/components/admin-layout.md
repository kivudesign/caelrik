# Admin layout

The frame of an admin screen: a skip link, an app bar with the user's menu, a sidebar with the navigation (the Telerik Drawer), and the main content with its breadcrumb and title. Four components that work together, or each on its own.

<Demo name="admin-layout" :min-height="520" />

<<< @/demos/admin-layout.php

## AdminLayout

```php
echo AdminLayout::make('app')
    ->brand('Acme', '/')
    ->navigation($navigation)
    ->userMenu($userMenu)
    ->breadcrumb($breadcrumb)
    ->title('Members')
    ->content($grid);   // a component, or Html::raw($html); a string is escaped text
```

- **On large screens** (992px and up, or the `breakpoint()` you choose), the sidebar stays beside the content, and scrolls on its own.
- **On small screens**, the app bar's menu button opens the sidebar as a panel: Bootstrap's offcanvas, a dialog that traps focus, closes with Escape and returns focus to the button. It needs `bootstrap.bundle.js`, as the [Modal](./modal) does.
- **Without JavaScript**, the sidebar is shown above the content on small screens.
- **A skip link** is the page's first tab stop; it moves focus to the main content.

| Method | Default | Use |
|---|---|---|
| `AdminLayout::make($id)` | an id of its own | The layout's `id`. |
| `brand($name, $url = null, $logo = null)` | none | The application's name, a link to `$url` (home), after its logo: an image URL, shown 2rem high. |
| `navigation($navigation)` | none | The side `Navigation`: a column on wide screens, a drawer on small ones. |
| `addNavigation($navigation)` | none | One more `Navigation` in the sidebar, under the first, e.g. a "Help" list. `navigation()` replaces them all. |
| `topNavigation($top = true)` | sidebar | Shows the first navigation as a bar in the app bar on wide screens, and still as a drawer on small ones. The other navigations, and the sidebar's header and footer, stay in the sidebar. |
| `breakpoint($breakpoint)` | `'lg'` | Where the sidebar stops being a drawer: `sm`, `md`, `lg`, `xl` or `xxl`, Bootstrap's breakpoints. |
| `userMenu($userMenu)` | none | The signed-in user's `UserMenu`, at the end of the app bar. |
| `breadcrumb($breadcrumb)` | none | The `Breadcrumb` above the title. |
| `title($title)` | none | The page's `h1`, under the breadcrumb. An empty title is none. |
| `description($description)` | none | A line under the title. |
| `actions(...$actions)` | none | Buttons at the end of the title's line, e.g. "New member": [actions](./actions), components or `Html::raw()`. |
| `appBarStart(...$items)` | none | More in the app bar, after the brand: a search box, a team switcher. |
| `appBar(...$items)` | none | More in the app bar, before the user menu: components or `Html::raw()`. |
| `sidebarHeader($content)` | none | At the top of the sidebar, above the navigation. |
| `sidebarFooter($content)` | none | At the bottom of the sidebar, under the navigation: a version, a help link. |
| `footer($content)` | none | A `footer` under the content. |
| `content($content)` | | The page: components or `Html::raw()`; a string is escaped. |
| `labels($labels)` | English | Translates `skip`, `openNavigation`, `navigation` and `close`. |
| `start()` / `end()` | | The layout's HTML before and after the content, to write the page between them in a template. `render()` is `start()`, the content, then `end()`. |

### In a template

The layout is built once, in PHP, and each page writes its content between `start()` and `end()`.

- **Laravel**: `<x-caelrik-admin-layout :layout="$layout">…</x-caelrik-admin-layout>`, in a Blade layout that the pages extend.
- **Symfony**: the `caelrik_layout_start(layout)` and `caelrik_layout_end(layout)` functions around the pages' block, in a Twig base template.
- **Plain PHP**: `echo $layout->start();`, the page, then `echo $layout->end();`.

The [Laravel](../guide/laravel) and [Symfony](../guide/symfony) examples build their layout this way.

### Sizes

The sizes are CSS custom properties, so a theme or a page can change them without a `style` attribute:

| Property | Default | Use |
|---|---|---|
| `--caelrik-sidebar-width` | `16rem` | The sidebar's width beside the content. |
| `--caelrik-appbar-height` | its content's (`3.5rem`) | The app bar's height; the sidebar sticks under it. |
| `--caelrik-appbar-logo-height` | `2rem` | The brand's logo. |

```css
.caelrik-admin { --caelrik-sidebar-width: 14rem; }
```

## Navigation

```php
$navigation = Navigation::make('main')->label('Main')
    ->item('Dashboard', '/')
    ->group('Members', static fn (Navigation $group) => $group
        ->item('All members', '/members')
        ->item('Invitations', '/members/invitations', badge: '3'))
    ->item('Settings', '/settings')
    ->current($_SERVER['REQUEST_URI']);
```

- **The current page**: the link to it has `aria-current="page"`. When no link is the page itself, e.g. `/members/42`, the closest section (`/members`) has `aria-current="true"`. Queries are ignored.
- **Groups** are native disclosures (`<details>`): they open and close with the keyboard and without JavaScript. A group holding the current link starts open.
- **Name each navigation** with `label()` when a page has more than one.
- **`horizontal()`** makes it a bar across the page, a site's menu: its groups drop down below their names, closed at first, and close with Escape, when another opens, or when focus or a click leaves.
- **Links only some users see**: `visible: false` leaves a link or a group out, so a menu can be built in one chain, e.g. `->item('Roles', '/roles', visible: $user->isAdmin())`. A group whose links are all hidden is left out, and a navigation with no link left renders nothing: a layout with no navigation left has no menu button and no sidebar.
- **Sections**: `group(..., collapsible: false)` is a heading over its links, always open.
- **`remember()`** keeps the groups the user opened or closed, in the browser's `localStorage`, between pages. The group holding the current page still opens.

| Method | Default | Use |
|---|---|---|
| `label($label)` | none | The landmark's name ("Main"). |
| `item($label, $url, $badge = null, $icon = null)` | **one link at least** | A link. `$badge` is a short text after it (a count); `$icon` is a [Bootstrap icon](../guide/icons)'s name, an `Icon`, or HTML you trust. Named options below. |
| `group($label, $build, $icon = null, $collapsible = true, $visible = true)` | | A group that opens and closes: `$build` adds its links, `fn (Navigation $group) => $group->item(...)`. Not collapsible, it is a section with a heading. |
| `current($url)` | none | The current page's URL or path: `$_SERVER['REQUEST_URI']`. |
| `horizontal($horizontal = true)` | column | A bar across the page instead of a column. |
| `remember($remember = true)` | off | Keeps open and closed groups between pages (a column only). |

`item()`'s named options:

| Option | Default | Use |
|---|---|---|
| `badgeVariant` | `'secondary'` | The badge's color: `primary`, `secondary`, `success`, `danger`, `warning`, `info`, `light` or `dark`. |
| `active` | by URL | `true` marks the link current whatever the URL; `false` never does, e.g. a link to `/` that is not "home". |
| `newTab` | `false` | Opens in a new tab, with `rel="noopener noreferrer"`. |
| `attributes` | `[]` | More attributes on the link, e.g. `['data-turbo' => 'false']`. `class`, `href`, `aria-current`, `target` and `rel` are the navigation's own. |
| `visible` | `true` | `false` leaves the link out. |

## Breadcrumb

```php
$breadcrumb = Breadcrumb::make()->item('Home', '/')->item('Members', '/members')->item('Ada Lovelace');
```

A navigation landmark named "Breadcrumb" (`label()` translates it) with an ordered list. The last item is the current page: `aria-current="page"`, and not a link.

| Method | Default | Use |
|---|---|---|
| `label($label)` | `'Breadcrumb'` | The landmark's name. |
| `item($label, $url = null, $icon = null)` | | A step; the last is the current page, not linked. `$icon` is a [Bootstrap icon](../guide/icons)'s name, an `Icon`, or HTML you trust. |

## UserMenu

```php
$userMenu = UserMenu::make('account')
    ->user('Ada Lovelace', 'ada@example.com', '/avatars/ada.jpg')
    ->link('Profile', '/profile')
    ->divider()
    ->action(Action::request('logout', 'Sign out', '/logout')->csrf($token));
```

- **A disclosure** (`<details>`), not an ARIA menu: it opens without JavaScript, and its links are read and reached as links. With JavaScript, Escape closes it and returns focus to its button, and it closes when focus or a click leaves it.
- **The picture**: a relative, `http` or `https` URL, or the user's initials. It is decorative: the user's name is the button's text (hidden on phones, still read).
- **Actions** such as Sign out are [request actions](./actions): a form that posts, with a confirmation if you want one.

| Method | Default | Use |
|---|---|---|
| `user($name, $detail = null, $avatar = null)` | **required** | The user: their name (the button), a line under it in the menu (an e-mail), their picture's URL. |
| `link($label, $url, $icon = null)` | | A link in the menu. `$icon` is a [Bootstrap icon](../guide/icons)'s name, an `Icon`, or HTML you trust. |
| `action($action)` | | An [action](./actions): Sign out is `Action::request('logout', 'Sign out', '/logout')`. |
| `divider()` | | A line between groups of items. |

## Accessibility

- Landmarks: a `header` (the app bar), the `navigation` and `breadcrumb` landmarks, an `aside` and the `main` content.
- Every part works from the keyboard; focus is visible, also in Windows High Contrast.
- The current page is announced in the navigation and the breadcrumb.
