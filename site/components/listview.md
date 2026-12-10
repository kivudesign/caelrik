# List view

A list of items with a pager: articles, people, products, notifications. Each item shows fields of its row: a title (a link if you want), a description, short meta texts, a picture or an icon, and actions. The user can page, search and sort, client-side or server-side.

<Demo name="listview" :min-height="620" />

<<< @/demos/listview.php

## Client-side or server-side

- **Client-side**: pass the rows with `rows()`. PHP writes every item, and the browser pages, searches and sorts them. Without JavaScript, every item is shown.
- **Server-side**: pass an endpoint with `url()`, and answer it with `respond()` using the same list (see [Data endpoints](../guide/data)). The browser asks for one page at a time: `?page=2&per_page=10&search=ada&sort=-published`.

```php
$list = ListView::make('articles')
    ->label('Articles')
    ->url('/articles/data')
    ->title('title')
    ->link('/articles/{id}')
    ->description('summary')
    ->meta('author', 'published')
    ->searchable()
    ->sorts(['-published' => 'Newest first', 'title' => 'Title']);

// GET /articles/data
echo json_encode($list->respond(new EloquentDataSource(Article::query()), $request->query()));
```

`respond()` sorts only by the list's sorts, searches only its title, description and meta fields, and sends only the fields the list shows and its actions read.

## Pictures

`image($field, $altField)` shows a picture in each item: `$field` names the row's field that holds the picture's URL, and `$altField` the field that says what it shows.

<Demo name="listview-images" :min-height="900" />

<<< @/demos/listview-images.php

- **The URL** is the row's value as it is: a path (`/uploads/trips/lake.jpg`), a relative URL, or an `http` or `https` URL (a CDN, an image service). When your rows hold a file name or a storage key, build the URL before passing them, e.g. `'photo' => $storage->url($trip->photo_path)`.
- **Without a picture**: a row whose field is empty, `null` or a URL that is not relative, `http` or `https` has no `<img>`; its item is laid out without one, in both layouts.
- **Its size**: in a list (`layout('list')`), a 72px square beside the text; in cards (`layout('cards')`), the card's width at 16:9, across the top. The picture is cropped to fill that box (`object-fit: cover`), never stretched, so pictures of any shape line up. Send pictures about that size, or twice it for sharp screens: a thumbnail, not the original.
- **Another size or shape**: change the `.caelrik-listview-image` class in your stylesheet, e.g. round avatars:

  ```css
  #members .caelrik-listview-image { width: 3rem; height: 3rem; border-radius: 50%; }
  ```

- **Loading**: each picture has `loading="lazy"`: the browser loads it when it comes near the screen, so a long list does not load every picture at once. A server-side list loads the pictures of the page it shows.
- **The text alternative**: with `$altField`, the picture's `alt` is that field's value ("Lake Kivu at dawn"). Without it, the picture is decorative (`alt=""`) and screen readers skip it: use this when the title already says what the picture shows, such as a person's photo next to their name.
- **Server-side**: `respond()` sends the picture's field and its alternative's field with the other fields the list shows.

## Icons

`icon($icon, $field = null, $color = 'primary', $colorField = null)` shows an icon where an item has no picture: centred in a tinted square with rounded corners, in the color's shade on its light tint. An item shows its picture or its icon, never both.

<Demo name="listview-icons" :min-height="640" />

<<< @/demos/listview-icons.php

- **One icon for every item**: `icon('bell')`. It takes a [Bootstrap icon](../guide/icons)'s name, an `Icon`, or HTML you trust.
- **An icon per row**: `icon('file-earmark', field: 'icon')`. The row's field names its icon (`'file-earmark-pdf'`, or `'prefix:name'` for a [registered set](../guide/icons)). When the field is empty or names no icon, the item takes `$icon`; without `$icon`, it has none.
- **A color per row**: `icon('file-earmark', field: 'icon', colorField: 'color')`. The row's field names its color (`'danger'`); when the field is empty or names no color, the item takes `$color`. The colors are primary, secondary, success, danger, warning, info and dark.
- **With pictures**: with both `image()` and `icon()`, an item with a picture shows it, and an item without one (an empty field, or a URL that is not relative, `http` or `https`) shows its icon instead.
- **Colors**: `primary` (the default), `secondary`, `success`, `danger`, `warning`, `info` and `dark`. Warning and info take their darker shade, as their own is too light on their tint; dark is light in dark mode.
- **Its size**: a 48px square with a 24px icon; in a list that also has pictures, a 72px square, the pictures' size, so the items' texts line up.
- **Server-side**: `respond()` writes each row's icon (its SVG) in the row's `_icon`, only for rows without a picture; the list's own icon is in its options, once. With `$colorField`, it also writes the row's color in `_iconColor`. The fields that name the icon and its color are not sent.
- **Accessibility**: the icon is decorative (`aria-hidden`): the title says what the item is. In forced-colors mode, its square keeps a border.

## Options

| Method | Default | Use |
|---|---|---|
| `label($label)` | none | The list's accessible name, e.g. 'Articles'. It also names the pager ("Pages of Articles"). |
| `title($field)` | **required** | The field that titles each item, as a heading. It also names the item's actions ("Delete Notes on the Engine"). Required. |
| `link('/articles/{id}')` | none | Makes the title a link; `{field}` takes the row's value, URL-encoded. |
| `description($field)` | none | A paragraph under the title. |
| `meta($field, ...)` | none | Short texts under it, e.g. the author and the date. |
| `image($field, $altField = null)` | none | A picture from a URL field: relative, `http` or `https` only. Without `$altField`, it is decorative. See [Pictures](#pictures). |
| `icon($icon, $field = null, $color = 'primary', $colorField = null)` | none | An icon where an item has no picture: the same for every item, or named by a field; its color too. See [Icons](#icons). |
| `headingLevel(3)` | `3` | The titles' heading level, 2 to 6: one below the heading above the list. |
| `layout('list')`, `layout('cards', 3)` | `list` | One item per line, or cards: one column on phones, two on small screens, `$columns` on large ones. |
| `rows(iterable $rows)` | none | Client-side items. |
| `url($url)` | none | Server-side mode. |
| `pageSize(10)` | `10` | Items per page. |
| `searchable()` | off | A search box over the titles, descriptions and meta texts. |
| `sorts(['-published' => 'Newest first', 'title' => 'Title'])` | none | The orders to choose from, the first by default; `-` sorts descending. |
| `actions(Action ...$actions)` | none | [Actions](./actions) for each item, including ones that open a form. |
| `emptyState($title, $description = null, $action = null)` | "No items to show" | What the list shows without items. |
| `labels([...])` | English | Translates `search`, `sort`, `pages` (with `{label}`), `previous`, `next`, `page` (with `{page}`), `showing` (with `{from}`, `{to}`, `{total}`), `empty`, `noMatches`, `reset`, `loading` and `failed`. |

## Accessibility

- **The list** is a `<ul>` named by `label()`, and each item's title is a heading, so screen reader users can jump from item to item.
- **The pager** is a `<nav>` named "Pages of Articles", with **Previous**, **Next** and page buttons. The current page has `aria-current="page"`; Previous and Next are disabled at the ends. Its buttons are 36px tall.
- **Changing page** moves focus to the list, so reading starts at its first item, and the status says which items are shown ("5–8 of 23").
- **Searching and sorting** start again from page 1. When nothing matches, the list says so, with a **Clear search** button that returns focus to the search box.
- **Pictures** take their text alternative from a field, or are decorative.

## Security

- Titles, descriptions, meta texts and picture alternatives are escaped. Link values are URL-encoded.
- Picture URLs other than relative, `http` or `https` are left out, so a `javascript:` URL cannot run.
- `respond()` sends only the fields the list uses; other columns of your rows never reach the browser.
