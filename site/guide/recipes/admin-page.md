# An admin page for records

A page to manage records: a grid that lists them, a **New member** button, and **Edit** and **Delete** on each row. Each form opens in a modal, is checked in the browser, then by your endpoint, and the grid shows the change without reloading the page.

It is the **Members** page of the plain PHP example: [try it in the example app](https://kivudesign.github.io/caelrik/example/members.html), or read its code in [`examples/plain/members.php`](https://github.com/kivudesign/caelrik/blob/main/examples/plain/members.php). Here it is in plain PHP, with the members in an array; the [last part](#in-laravel-and-symfony) says what changes with a framework.

You will use: [Grid](../../components/grid) and its [row actions](../../components/grid#row-actions), [Action](../../components/actions#forms-in-a-modal) with a form in a modal, [Form](../../components/form), and an [endpoint](../data) for the rows.

## 1. The form

One form for both **New member** and **Edit**: the same fields and the same rules. `required()` and `email()` are checked in the browser before anything is sent.

```php
use Caelrik\Ui\Components\Form;
use Caelrik\Ui\Components\Form\Field;

const MEMBER_ROLES = ['admin' => 'Administrator', 'editor' => 'Editor', 'viewer' => 'Viewer'];

$memberForm = static fn (string $id): Form => Form::make($id)->add(
    Field::text('name', 'Name')->required()->maxLength(80),
    Field::email('email', 'E-mail')->required(),
    Field::select('role', MEMBER_ROLES, 'Role')->required(),
);
```

It is a function because each modal needs a form of its own, with its own `id`.

## 2. The grid and its row actions

```php
use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Grid;
use Caelrik\Ui\Components\Grid\Column;
use Caelrik\Ui\Components\Grid\Filter;

$members = Grid::make('members')
    ->caption('Members')
    ->url('/members/data')
    ->pageSize(10)
    ->column('id', 'ID', static fn (Column $c) => $c->hidden())
    ->column('name', 'Name')
    ->column('email', 'E-mail')
    ->column('role', 'Role', static fn (Column $c) => $c
        ->format(static fn (string $role): string => MEMBER_ROLES[$role] ?? $role)
        ->filter(Filter::select(MEMBER_ROLES)))
    ->actions(
        Action::request('edit', 'Edit', '/members/{id}')
            ->method('PATCH')
            ->icon('pencil')
            ->csrf($_SESSION['csrf'])
            ->form($memberForm('member-edit'), 'Edit {name}', 'Save'),
        Action::request('delete', 'Delete', '/members/{id}')
            ->method('DELETE')
            ->variant('danger')
            ->icon('trash')
            ->confirm('Delete {name}?', 'This cannot be undone.')
            ->csrf($_SESSION['csrf']),
    );
```

- **`url()`**: the grid asks `/members/data` for each page of rows. The server sorts, searches and pages (step 4).
- **`id`** is a hidden column: the actions' URLs need it (`{id}`), and the endpoint only sends the grid's columns.
- **The role** is stored as a key (`editor`), shown as its label (`Editor`) with [`format()`](../../components/grid#formatting-cells), and filtered with a select.
- **Edit** opens the form in a modal, filled with the row's values: `role` is a column, so its select shows the member's role. **Save** sends the fields with `PATCH`.
- **Delete** asks first, then sends `DELETE`.
- After either, the grid loads its page of rows again, and the focus goes back to the row.

## 3. The New member button

```php
$newMember = Action::request('new-member', 'New member', '/members')
    ->variant('primary')
    ->solid()
    ->icon('plus-lg')
    ->csrf($_SESSION['csrf'])
    ->form($memberForm('member-new'), 'New member', 'Add');
```

```php
<?= $newMember ?>
<?= $members ?>
```

A row action reloads its grid by itself. **New member** is outside the grid, so the page reloads it when the member is added, from the `caelrik:action` event every action fires:

```js
document.addEventListener('caelrik:action', (event) => {
  if (event.detail.ok && event.detail.name === 'new-member') {
    document.getElementById('members').caelrik?.ajax.reload();
  }
});
```

Put it in your page's script file, or in a `<script>` with your [CSP nonce](../csp).

## 4. The endpoints

The rows, for the grid. `respond()` reads the grid's request, and sends only its columns:

```php
use Caelrik\Ui\Data\ArrayDataSource;

// GET /members/data
header('Content-Type: application/json');
echo json_encode($members->respond(new ArrayDataSource($rows), $_GET));
```

With a database, use a [data source](../data#data-sources) that queries it: `EloquentDataSource`, `DoctrineDataSource`, or your own.

The changes. Each one checks the CSRF token, then the fields, and answers JSON:

```php
// The method: a form in a modal posts it in _method (PATCH); Delete sends DELETE.
$method = strtoupper((string) ($_POST['_method'] ?? $_SERVER['REQUEST_METHOD']));
$token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_token'] ?? '');
if (!hash_equals($_SESSION['csrf'], $token)) {
    http_response_code(419);
    exit('Invalid CSRF token.');
}

// DELETE /members/{id}
if ($method === 'DELETE') {
    $repository->delete($id);
    echo json_encode(['message' => 'The member was deleted.']);
    exit;
}

// POST /members and PATCH /members/{id}: check every field again, since a request can come
// from anywhere, not only from your form.
$name = trim((string) ($_POST['name'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$role = (string) ($_POST['role'] ?? '');
$errors = [];
if ($name === '' || mb_strlen($name) > 80) {
    $errors['name'][] = 'Enter a name of 80 characters at most.';
}
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    $errors['email'][] = 'Enter a valid e-mail address.';
} elseif ($repository->emailTaken($email, except: $id)) {
    $errors['email'][] = 'Another member already has this address.';
}
if (!isset(MEMBER_ROLES[$role])) {
    $errors['role'][] = 'Choose a role.';
}
if ($errors !== []) {
    http_response_code(422);
    echo json_encode(['message' => 'Check the fields.', 'errors' => $errors]);
    exit;
}

$id === null ? $repository->add($name, $email, $role) : $repository->update($id, $name, $email, $role);
http_response_code($id === null ? 201 : 200);
echo json_encode(['message' => "$name was saved."]);
```

What the page does with each answer:

| Answer | The page |
|---|---|
| 2xx with a `message` | Closes the modal, shows the message in a toast, and reloads the grid. |
| 422 with `errors` | Keeps the modal open, shows each message under its field, and moves the focus to the first one. |
| Another error | Keeps the modal open, with the `message` at the top of the form. |

Answer with `Content-Type: application/json`. Without it, the page cannot read the message, and says that the request failed.

## In Laravel and Symfony

The page and its components are the same. What changes is the endpoints:

- **Routes**: `GET /members/data`, `POST /members`, `PATCH /members/{member}` and `DELETE /members/{member}`. Laravel and Symfony read the method a form posts in `_method`.
- **CSRF**: give `csrf()` the framework's token (`csrf_token()` in Laravel, `csrf_token('members')` in Symfony). Laravel checks the `X-CSRF-TOKEN` header by itself; in Symfony, check it with `isCsrfTokenValid()`.
- **The fields**: in Laravel, `$request->validate([...])` answers a 422 with `errors` by itself, in the shape the form reads, because the request asks for JSON. In Symfony, answer a `JsonResponse` with `errors` by field, from the Validator's violations.
- **The rows**: `$members->respond(new EloquentDataSource(Member::query()), $request->query())`, or `DoctrineDataSource` (see [Laravel](../laravel) and [Symfony](../symfony)).
- **Authorization**: protect each route as the page, with your middleware, policies or voters. `respond()` does not check who asks.
