# Actions

Buttons that do something: open a page, or send a request to your endpoint, after a confirmation when it matters. Use them on their own, in a toolbar or a page, [in a grid's rows](./grid#row-actions), or [for the rows selected in a grid](./grid#row-selection-and-bulk-actions).

<Demo name="actions" :min-height="520" />

<<< @/demos/actions.php

## Links and requests

```php
use Caelrik\Ui\Components\Action;

// A link: an ordinary <a href>.
echo Action::link('new', 'New member', '/members/create')->variant('primary')->solid();

// A request: a form that posts to your endpoint.
echo Action::request('delete', 'Delete', '/members/7')
    ->method('DELETE')
    ->variant('danger')
    ->confirm('Delete Ada Lovelace?', 'This cannot be undone.')
    ->csrf($csrfToken);
```

- **With JavaScript**, a request action:
  1. asks for confirmation when it has one;
  2. sends the request with `fetch`, with its method and the CSRF token in a header;
  3. shows the `message` of the JSON answer in a toast, or an error toast when the request fails.
- **Without JavaScript**, a request action is a form that posts, with the method in `_method` (Laravel and Symfony read it) and the token in a hidden field. There is no confirmation then.

## Options

| Method | Default | Use |
|---|---|---|
| `Action::link($name, $label, $url)` | | A link to a page. `$name`: a letter, then letters, digits, `-` and `_`. In a grid's row, `{field}` in `$url` takes the row's value. |
| `Action::request($name, $label, $url)` | | A request to an endpoint. |
| `method($method)` | `POST` | The request's method: `POST`, `PUT`, `PATCH` or `DELETE`. |
| `variant($variant)` | `secondary` | The button's color, outlined: `primary`, `secondary`, `success`, `danger`, `warning`, `info` or `dark`. |
| `solid($solid = true)` | outlined | A filled button. |
| `icon($icon, $position = 'start')` | none | An icon before the label (`'end'`: after it): a [Bootstrap icon](../guide/icons)'s name, an `Icon`, or HTML you trust. |
| `iconOnly($iconOnly = true)` | off | The icon alone: the label stays the button's name for screen readers, and its tooltip. Needs an `icon()`. |
| `confirm($question, $detail = null)` | none | Asks first, in a dialog titled by the question. The confirm button repeats the action's label. |
| `ariaLabel($ariaLabel)` | the label | The accessible name, when the label alone is ambiguous: `'Delete {name}'`. |
| `csrf($token, $field = '_token', $header = 'X-CSRF-TOKEN')` | none | The CSRF token: a hidden field for the form, a header for `fetch`. |
| `ajax($target)` | off | A link that updates only the element with this id, without leaving the page (see [Updating a part of the page](#updating-a-part-of-the-page)). |
| `refreshes(...$ids)` | none | Once the request succeeded, these components load their data again (see [Refreshing other components](#refreshing-other-components)). |
| `form($form, $title = null, $submitLabel = null, $size = null)` | none | Opens a form in a modal and sends it (see [Forms in a modal](#forms-in-a-modal)). `$size`: `sm`, `lg` or `xl`. |
| `labels($labels)` | English | Translates `cancel` and `failed`. |

`{field}` in the URL, the question, the detail and the accessible name is replaced by the row's value in a grid, and is URL-encoded in the URL.

## Forms in a modal

A request action with a `form()` opens it in a modal, and **Save** sends its fields to the action's URL. In a grid's row, the form opens with the row's values:

```php
Grid::make('members')
    ->column('id', 'ID', static fn (Column $c) => $c->hidden())
    ->column('name', 'Name')
    ->column('role', 'Role')
    ->actions(
        Action::request('edit', 'Edit', '/members/{id}')
            ->method('PATCH')
            ->csrf($token)
            ->form(Form::make('member-form')->add(
                Field::text('name', 'Name')->required(),
                Field::select('role', ['engineer' => 'Engineer', 'director' => 'Director'], 'Role'),
            ), 'Edit {name}', 'Save'),
    );
```

- **The values**: fields named like the row's columns take the row's values; other fields keep the form's own. Only the form's fields are written in the page, not the whole row.
- **The title** takes the row's values (`Edit {name}`), and so must name declared columns.
- **The buttons**: the modal has **Cancel** and `$submitLabel` (the action's label by default), in place of the form's own submit button.
- **Checks**: the form's rules (`required()`, `email()`, `min()`...) are checked in the browser first, as in any Caelrik form.
- **The request** is a form-encoded `POST`, with `_method` set to the action's method and the action's CSRF field and header, so PHP reads it in `$_POST`.
- **The answer**:
  - **2xx**: the modal closes, its `message` is shown, and `caelrik:action` fires. A server-side grid reloads its rows; a client-side grid shows the values of `{"data": {...}}`, if the answer has them.
  - **422** with `errors` (`{"name": ["This name is taken."]}`, Laravel's shape): each error is shown on its field, and focus moves to the first. Other errors and messages go in an alert at the top of the form.
- **Once per page**: `render()` writes the modal too; a grid writes it once for all its rows. On a page, `render(modal: false)` and `renderModal()` place them apart.
- **Without JavaScript**, the button is not shown: the form needs it.

## The endpoint

Answer with JSON. A `message` is shown in a toast, a success for a 2xx status and an error otherwise:

```php
// DELETE /members/{id}
// Check authorization and the CSRF token first.
$member->delete();
header('Content-Type: application/json');
echo json_encode(['message' => "{$member->name} was deleted."]);
```

An operation that goes on after the answer (an export, an import) names the [progress](./display#following-an-operation-on-the-server) that follows it; the progress then asks its URL until the operation is done:

```php
// POST /exports: the operation is queued.
http_response_code(202);
header('Content-Type: application/json');
echo json_encode(['message' => 'The export started.', 'progress' => ['id' => 'export', 'url' => "/jobs/{$job->id}"]]);
```

An answer can also give a [timeline](./timeline#a-live-timeline) its new events, e.g. the comment just posted, and make it follow a URL:

```php
// POST /orders/1042/comments: the comment is saved.
echo json_encode([
    'message' => 'Your comment is posted.',
    'timeline' => ['id' => 'order', 'events' => [new TimelineEvent('Ada commented', 'Just now', $text, icon: 'chat')]],
]);
```

After every request, the form fires `caelrik:action`, with `{name, method, ok, status, data}` in `event.detail`:

```js
document.addEventListener('caelrik:action', (event) => {
  if (event.detail.ok && event.detail.name === 'archive') {
    window.location.reload();
  }
});
```

## Refreshing other components

`refreshes()` names components that load their data again once the request succeeded: the grid a **New member** button adds to, the figures a **Close the ticket** button changes.

```php
echo Action::request('new-member', 'New member', '/members')
    ->form($memberForm, 'New member', 'Add')
    ->refreshes('members', 'kpi-members');
```

| Component | Loads again |
|---|---|
| [Grid](./grid) or [List view](./listview) with `url()` | Its page of rows, on the same page, with its search, filters and sort. |
| [Chart](./chart) or [Gauge](./gauge) with `url()` | Its data, for the period shown. |
| [Scheduler](./scheduler) | The events of the dates shown. |

- **Ids** of components on the same page. One that is not there is said in the console.
- **Only after a success** (a 2xx answer): a refused or failed request changes nothing.
- **A grid's or a list's own rows** reload it already: name it only from an action outside it, or in a bulk action to refresh others too.
- **A component without `url()`** has nothing to load again: the console says so for a grid or a list. To update one built by the page, use [`ajax()`](#updating-a-part-of-the-page) on a link, or reload the page.
- **From your script**: `Caelrik.refresh('members', 'kpi-members')` does the same, e.g. after a message from a WebSocket. Each component receives a `caelrik:refresh` event.

## Updating a part of the page

`ajax($target)` makes a link update one element of the page instead of opening a new one: the next page of a list, another week of a calendar, a filtered panel.

```php
echo Action::link('older', 'Older orders', '?page=' . ($page + 1))->ajax('orders');
```

1. The link's page is fetched in the background. Its request has an `X-Caelrik-Target: orders` header: a server may answer with that element alone, or the whole page as usual.
2. The element with the id `orders` in the answer takes the place of the page's. Its components start, and it fires `caelrik:updated` with `{url}`.
3. The address bar follows the link, so a reload or Back shows the same. Back and Forward bring the element back as it was.

- **What is said**: the element's `data-caelrik-updated` text, if it has one ("Orders, page 2"), in a status region once it is there. While it loads, the element is `aria-busy`. When the link was inside the element, the focus goes to the same link in the new one.
- **Without JavaScript**, or when the request fails or the answer has no such element, the link opens as usual.
- **Same site only**: a link to another site, or a click with Ctrl, Shift or the middle button, opens as usual. Scripts in the answer are left out.
- **Only links**: a request action is already sent without leaving the page.

## Accessibility

- **The confirmation** is a modal `alertdialog`:
  - the question is its name, and the detail is its description;
  - **Cancel** has the focus first, so pressing Enter does not confirm by accident;
  - Escape cancels, and focus returns to the button.
- **Outlined buttons** use Bootstrap's text-emphasis colors, which keep 4.5:1 contrast in light and dark mode. Focus stays visible in Windows High Contrast.
- **A request in progress** marks its button `aria-disabled`, and a second press is ignored.
- **A form in a modal** is a dialog named by its title; the button says it opens one (`aria-haspopup="dialog"`). Focus starts in the first field, Escape closes it, and focus returns to the button. Errors are each field's description (`aria-describedby`), and the alert for the others is announced.

## Security

- The endpoint must check authorization and the CSRF token, as for any form.
- Row values are URL-encoded in URLs, so a value cannot turn a link into a `javascript:` URL. In texts, they are escaped.
