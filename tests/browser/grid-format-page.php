<?php

/**
 * Grids with formatted columns (Column::format()), included by server.php: GET /grid-format
 * (rows given to rows(), and rows loaded from GET /grid-format/data).
 */

declare(strict_types=1);

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\Badge;
use Caelrik\Ui\Components\Grid;
use Caelrik\Ui\Components\Grid\Column;
use Caelrik\Ui\Data\ArrayDataSource;
use Caelrik\Ui\Support\Html;

$orders = [
    ['ref' => 'A-1', 'status' => 'paid', 'customer' => 'Ada <Lovelace>', 'customer_id' => 7],
    ['ref' => 'A-2', 'status' => 'open', 'customer' => 'Alan Turing', 'customer_id' => 8],
    ['ref' => 'A-3', 'status' => 'paid', 'customer' => 'Grace Hopper', 'customer_id' => 9],
];
$grid = static fn (string $id): Grid => Grid::make($id)
    ->caption($id === 'local-orders' ? 'Orders' : 'Remote orders')
    ->column('ref', 'Order')
    ->column('status', 'Status', static fn (Column $c) => $c->format(
        static fn (string $status) => Badge::make()->text(ucfirst($status))
            ->color($status === 'paid' ? 'success' : 'warning'),
    ))
    ->column('customer', 'Customer', static fn (Column $c) => $c->format(
        static fn (string $name, array $row) => Html::raw(sprintf(
            '<a href="/customers/%d">%s</a>',
            $row['customer_id'],
            Html::escape($name),
        )),
    ));

$remote = $grid('remote-orders')->url('/grid-format/data');
if ($path === '/grid-format/data') {
    header('Content-Type: application/json');
    echo json_encode($remote->respond(new ArrayDataSource($orders), $_GET));

    return;
}
$mode = ($_GET['mode'] ?? '') === 'dark' ? 'dark' : 'light';
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= $mode ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>Formatted grids (<?= $mode ?>)</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <script src="/vendor/jquery/jquery.min.js" defer></script>
    <script src="/vendor/bootstrap/js/bootstrap.bundle.min.js" defer></script>
    <?= Assets::tags('/assets') ?>
</head>
<body>
<main class="container py-3">
    <h1>Formatted grids</h1>
    <?= $grid('local-orders')->rows($orders)->render() ?>
    <?= $remote->render() ?>
</main>
</body>
</html>
