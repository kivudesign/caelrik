# A form in a modal

A button opens a dialog with a form; the server checks it; on an error the dialog shows it on its field, and on success it closes and the page says so. There are two ways, and the choice depends on what happens after:

| | [A modal around your form](#a-modal-around-your-form) | [A form sent by an action](#a-form-sent-by-an-action) |
|---|---|---|
| **Sent** | As a page: the form posts, and the server answers with a page | In the background: the page stays, and the server answers JSON |
| **After** | A redirect, with a message | A toast, and a grid reloads its rows |
| **Without JavaScript** | Works: the form shows in the page | The button is not shown |
| **For** | A form that stands alone: subscribe, contact, settings | Records in a grid: New, Edit (see [An admin page for records](./admin-page)) |

## A modal around your form

The newsletter form of the example's [Modal page](https://kivudesign.github.io/caelrik/example/modal.html) ([`examples/plain/ui.php`](https://github.com/kivudesign/caelrik/blob/main/examples/plain/ui.php)). The form posts to `/newsletter`, like any form. On an error, the page comes back with the modal open and the message on its field; on success, it redirects and shows a notification.

```php
use Caelrik\Ui\Components\Form;
use Caelrik\Ui\Components\Form\Field;
use Caelrik\Ui\Components\Modal;
use Caelrik\Ui\Components\Notification;

$errors = [];

// POST /newsletter
if ($path === '/newsletter' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['_token'] ?? ''))) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
    if (filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Please enter a valid e-mail address.';
    } else {
        // Post/Redirect/Get: the message waits in the session for the next page.
        $_SESSION['flash']['success'][] = sprintf('%s is now subscribed.', $_POST['email']);
        header('Location: /modal', true, 303);
        exit;
    }
}

$form = Form::make('newsletter')
    ->action('/newsletter')
    ->csrf($_SESSION['csrf'])
    ->add(Field::email('email', 'E-mail address')->required()->help('One e-mail per month, no spam.'))
    ->errors($errors)
    ->values($errors === [] ? [] : $_POST)   // what was typed, back in its field
    ->submit(null);                          // no button in the form: the modal has it

$modal = Modal::make('newsletter-modal')
    ->title('Subscribe to the newsletter')
    ->body($form)
    ->cancelButton()
    ->button('Subscribe', 'primary', attributes: ['type' => 'submit', 'form' => 'newsletter'])
    ->staticBackdrop()
    ->open($errors !== []);                  // open again when the server found an error

$flash = $_SESSION['flash'] ?? [];
unset($_SESSION['flash']);
$notification = Notification::make('flash')->fromFlash($flash);
```

```php
<?= $modal->trigger('Subscribe to the newsletter') ?>
<?= $modal ?>
<?= $notification ?>
```

- **The button in the footer** sends the form from outside it: `'form' => 'newsletter'` is the form's id. `submit(null)` leaves out the form's own button.
- **`open($errors !== [])`**: the page that comes back after an error opens the modal at once, with the message under the field and what was typed in it. The focus goes into the dialog.
- **`staticBackdrop()`**: a click outside does not close it, so a half-filled form is not lost. Escape and **Cancel** still do.
- **The message after the redirect**: `fromFlash()` shows each message of the session in a toast, its color from its key (`success`, `error` or `danger`, `warning`, `info`).
- **The form's rules** (`required()`, `email()`) are checked in the browser first; the server checks again, since a request can come from anywhere.

## A form sent by an action

An action's form opens in a modal, is sent in the background, and shows the server's errors on its fields without leaving the page. In a grid's row, it opens filled with the row's values.

```php
use Caelrik\Ui\Components\Action;

echo Action::request('new-member', 'New member', '/members')
    ->variant('primary')
    ->solid()
    ->csrf($_SESSION['csrf'])
    ->form(Form::make('member-new')->add(
        Field::text('name', 'Name')->required(),
        Field::email('email', 'E-mail')->required(),
    ), 'New member', 'Add')
    ->refreshes('members');   // the grid of members loads its rows again once one is added
```

The endpoint answers JSON:

```php
// POST /members
if ($errors !== []) {
    http_response_code(422);
    echo json_encode(['message' => 'Check the fields.', 'errors' => ['email' => ['This address is taken.']]]);
    exit;
}
echo json_encode(['message' => "$name was added."]);
```

- **2xx**: the modal closes, the `message` shows in a toast, and the page fires `caelrik:action` with `{name, ok, status, data}`. A grid whose row sent it reloads its rows, and so do the components `refreshes()` names.
- **422 with `errors`**: the modal stays open, each message under its field, the focus on the first one. Laravel's `$request->validate()` answers this way by itself.
- **The modal's buttons** are **Cancel** and the last argument (`Add`).

The whole page, with Edit and Delete in a grid, is [An admin page for records](./admin-page).
