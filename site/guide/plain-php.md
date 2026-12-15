# Plain PHP

Caelrik needs no framework: components are plain PHP objects and `Assets::tags()` writes the asset tags.

## Assets

Copy the bundle to your web root, and again after each update, for example in a deployment script:

```bash
cp -r vendor/caelrik/ui/public public/vendor/caelrik
vendor/bin/caelrik-check   # checks the extensions, and the assets in public/vendor/caelrik
```

`caelrik-check` takes the assets' folder when it is another one: `vendor/bin/caelrik-check web/assets/caelrik` (see [Check the setup](./getting-started#check-the-setup)).

Or skip the copy and load it from the CDN: `Assets::tags(Assets::cdnUrl())` (see [Getting started](./getting-started#or-use-the-cdn-or-npm)).

```php
<?= Caelrik\Ui\Assets::tags('/vendor/caelrik') ?>
<?= Caelrik\Ui\Assets::tags('/vendor/caelrik', customTheme: '/css/acme.css') ?>
<?= Caelrik\Ui\Assets::tags('/vendor/caelrik', nonce: $cspNonce) ?>
```

## A page with a server-side grid

```php
<?php
require __DIR__ . '/../vendor/autoload.php';

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\Grid;
use Caelrik\Ui\Data\ArrayDataSource;

$grid = Grid::make('people')
    ->caption('People')
    ->url('/people.json')
    ->column('name')
    ->column('email', 'E-mail');

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/people.json') {
    header('Content-Type: application/json');
    echo json_encode($grid->respond(new ArrayDataSource(require 'people.php'), $_GET));
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>People</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
    <?= Assets::tags('/vendor/caelrik') ?>
</head>
<body>
<main class="container py-4">
    <?= $grid ?>
</main>
</body>
</html>
```

## Forms and CSRF

Give forms a token and check it with `hash_equals()`. Check the values with the form's own rules (`validate()`), and pass the errors and the old input back, so the form shows them:

```php
$form = Form::make('contact')
    ->action('/contact')
    ->csrf($_SESSION['csrf'])
    ->add(Field::email('email')->required(), Field::textarea('message')->required()->minLength(10));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = $form->validate($_POST);   // ['email' => 'Enter an e-mail address, such as name@example.com.']
    if ($errors === []) {
        // Send the message, then redirect.
    }
    $form->errors($errors)->values($_POST);
}
```

Client-side validation is a convenience only: `validate()` checks the same rules on the server, where they count.

## The example

`examples/plain/` in the repository is a complete admin application, made only of Caelrik components: an [AdminLayout](../components/admin-layout) with a sidebar menu, a dashboard (stats, a chart, an agenda), and a page for each component: a server-side grid, charts, an editable diagram, an editable org chart, an editable calendar, forms with a rich text editor and uploads, a file manager, tabs, a modal and notifications, and the theme builder. A switch in the app bar changes between light and dark mode.

```bash
composer install && npm install && npm run build
php -S localhost:8000 examples/plain/index.php
```

The **Open it in the example app** link above each demo opens its page in a static copy of this example, built with the site. It has no server: it shows every page, and a change there says that nothing is saved.
