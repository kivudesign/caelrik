<?php

/**
 * A page with no jQuery, included by server.php: a grid, a chart and a form with a searchable
 * select (GET /no-jquery), or a File Manager, which loads Caelrik's jQuery (GET /no-jquery/files).
 */

declare(strict_types=1);

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\Chart;
use Caelrik\Ui\Components\FileManager;
use Caelrik\Ui\Components\Form;
use Caelrik\Ui\Components\Form\Field;
use Caelrik\Ui\Components\Grid;

/** @var string $path */
$files = $path === '/no-jquery/files'
    ? FileManager::make('files')->title('Shared files')->url('/files/connector')->assetsUrl('/elfinder')->height(380)
    : null;
$people = Grid::make('people')->caption('People')
    ->column('name', 'Name')->column('city', 'City')
    ->rows([
        ['name' => 'Ada', 'city' => 'London'],
        ['name' => 'Grace', 'city' => 'New York'],
        ['name' => 'Linus', 'city' => 'Helsinki'],
    ]);
$orders = Chart::make('orders')->type('bar')->title('Orders')
    ->labels(['Jan', 'Feb', 'Mar'])->dataset('Web', [5, 7, 6]);
$contact = Form::make('contact')
    ->action('/no-jquery')
    ->add(
        Field::text('name')->required(),
        Field::email('email')->required(),
        Field::select('city', ['lon' => 'London', 'hel' => 'Helsinki'])->searchable(),
    )
    ->submit('Send');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>No jQuery</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <script src="/vendor/bootstrap/js/bootstrap.bundle.min.js" defer></script>
    <?= Assets::tags('/assets') ?>
</head>
<body>
<main class="container py-3">
    <h1>No jQuery</h1>
<?php if ($files !== null) : ?>
    <?= $files ?>
<?php else : ?>
    <?= $people ?>
    <?= $orders ?>
    <?= $contact ?>
<?php endif ?>
</main>
</body>
</html>
