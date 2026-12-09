# Menus and toolbar

Buttons that open a menu of links and actions (the Telerik DropDownButton), a main action with a menu beside it (SplitButton), a context menu for an element, and a toolbar to hold them. They follow the WAI-ARIA [menu button](https://www.w3.org/WAI/ARIA/apg/patterns/menu-button/) and [toolbar](https://www.w3.org/WAI/ARIA/apg/patterns/toolbar/) patterns.

<Demo name="menus" :min-height="300" />

<<< @/demos/menus.php

## MenuButton

```php
MenuButton::make('export')->label('Export')
    ->link('CSV', '/members.csv')
    ->link('PDF', '/members.pdf', disabled: true)
    ->divider()
    ->action(Action::request('email', 'E-mail me the list', '/members/email')->csrf($token));
```

| Method | Default | Use |
|---|---|---|
| `MenuButton::make($id)` | an id of its own | The element's `id`. |
| `label($label)` | **required** | The button's text. |
| `icon($icon)` | none | An icon before the label: a [Bootstrap icon](../guide/icons)'s name, an `Icon`, or HTML you trust. |
| `link($label, $url, $disabled = false, $icon = null)` | **one item at least** | A link. A disabled one is shown, and cannot be chosen. |
| `action($action)` | | An [action](./actions): a link, or a request with its confirmation or its form. |
| `divider()` | | A line between groups of items. |
| `variant($variant, $solid = false)` | `secondary`, outlined | The button's color: `primary`, `secondary`, `success`, `danger`, `warning`, `info`, `light` or `dark`; `solid: true` fills it. |
| `small($small = true)` | off | A small button. |
| `align($align)` | `start` | `start`: the menu's left edge under the button's; `end`: right edges aligned. |

**From the keyboard**: Enter, Space or Down open the menu on its first item, Up on its last. Down, Up, Home, End and a letter move between items; Enter and Space choose; Escape closes and returns focus to the button, and Tab closes. Choosing an action gives focus back to the button first, so its confirmation returns focus there.

**Without JavaScript**, the button is hidden and the items are a plain list of links and forms.

## SplitButton

```php
SplitButton::make('save')
    ->main(Action::request('save', 'Save', '/posts/1')->variant('primary')->solid())
    ->variant('primary', solid: true)
    ->link('Preview', '/posts/1/preview')
    ->action(Action::request('draft', 'Save as draft', '/posts/1/draft'));
```

The main action is any `Action`; the arrow beside it is a menu button named "More options" (`labels(['more' => ...])`), with the same items and keys as a `MenuButton`.

| Method | Default | Use |
|---|---|---|
| `main($action)` | **required** | The main `Action`: the button's own click. |
| `link()`, `action()`, `divider()` | **one item at least** | The arrow's menu items, as a `MenuButton`'s. |
| `variant($variant, $solid = false)` | `secondary`, outlined | The arrow's color: give it the main action's. |
| `labels($labels)` | English | Translates `more`: `'More options'`. |

## Toolbar

```php
Toolbar::make('member-tools')->label('Member')
    ->add(Action::link('edit', 'Edit', '/members/42/edit'))
    ->separator()
    ->add($exportMenu, $saveSplit);
```

A named row of controls (`role="toolbar"`): components, or `Html::raw()` for your own. It is one tab stop: Left, Right, Home and End move between its controls, while a field keeps its own Left and Right, and a menu button its own keys.

| Method | Default | Use |
|---|---|---|
| `label($label)` | **required** | The toolbar's accessible name ("Member"). |
| `add(...$items)` | | Controls: components (`Action`, `MenuButton`, `SplitButton`…) or `Html::raw()`; a string is escaped. |
| `separator()` | | A line between groups of controls. |

## ContextMenu

```php
ContextMenu::make('file-menu')->for('#files [data-id]')->label('File actions')
    ->link('Open {name}', '/files/{id}')
    ->divider()
    ->action(Action::request('delete', 'Delete', '/files/{id}')->method('DELETE')->confirm('Delete {name}?'));
```

- **It opens** on an element matching `for()`: a right click, or **Shift+F10** or the **Menu** key while the element or something in it has focus.
- **`{field}`** in its links, texts, URLs and confirmations takes the element's `data-field` value: `data-id="7"` fills `{id}`. Values are URL-encoded in URLs and escaped in texts.
- **Escape** closes it and returns focus to the element.
- **A context menu is a shortcut.** Offer the same actions another way too, a row's buttons or a `MenuButton`, for users who never right-click and on touch screens. Actions that open a form are not supported here.

| Method | Default | Use |
|---|---|---|
| `for($selector)` | **required** | A CSS selector for the elements it opens on: `'#files [data-id]'`. |
| `label($label)` | `'Actions'` | The menu's accessible name. |
| `link($label, $url, $icon = null)` | **one item at least** | A link; `{field}` takes the element's `data-field`. |
| `action($action)` | | An `Action::link()` or `Action::request()`, with its confirmation. Not one with a form. |
| `divider()` | | A line between groups of items. |

## A horizontal navigation

For a site's menu bar, use [Navigation](./admin-layout#navigation) with `horizontal()`: a bar of links whose groups drop down, and close with Escape, when another opens, or when focus or a click leaves. It follows the WAI-ARIA disclosure navigation pattern, which suits a website better than an application menubar.

## Accessibility

- The menu button has `aria-haspopup="menu"` and `aria-expanded`, and controls a `menu` it names. Items are `menuitem`s, and disabled ones `aria-disabled`.
- Outlined buttons keep 4.5:1 contrast in light and dark mode, and focus is visible in Windows High Contrast.
