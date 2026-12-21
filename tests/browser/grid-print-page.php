<?php

/**
 * Grids that export to print, a wide one and a narrow one, included by server.php:
 * GET /grid-print.
 */

declare(strict_types=1);

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\Grid;

$fields = [
    'ref' => 'Order', 'customer' => 'Customer', 'email' => 'E-mail', 'street' => 'Street',
    'city' => 'City', 'country' => 'Country', 'product' => 'Product', 'quantity' => 'Quantity',
    'price' => 'Unit price', 'total' => 'Total', 'status' => 'Status', 'shipped' => 'Shipped on',
    'carrier' => 'Carrier', 'tracking' => 'Tracking number', 'notes' => 'Notes',
];
$rows = [];
foreach (range(1, 12) as $n) {
    $rows[] = [
        'ref' => sprintf('ORD-2026-%05d', $n), 'customer' => 'Margaret Hamilton-Lovelace',
        'email' => "margaret.hamilton.$n@example-company.com", 'street' => '1600 Amphitheatre Parkway',
        'city' => 'San Francisco', 'country' => 'United States of America', 'product' => 'Ergonomic standing desk',
        'quantity' => $n, 'price' => '1,249.00', 'total' => number_format($n * 1249, 2), 'status' => 'Awaiting shipment',
        'shipped' => '2026-12-21', 'carrier' => 'International Express', 'tracking' => "1Z999AA1012345678$n",
        'notes' => 'Leave the parcel with the neighbour if nobody answers the door',
    ];
}
$grid = Grid::make('wide-orders')->caption('Orders')->export('print')->rows($rows);
foreach ($fields as $field => $title) {
    $grid->column($field, $title);
}
$narrow = Grid::make('narrow-orders')->caption('Totals')->export('print')
    ->column('ref', 'Order')->column('total', 'Total')->rows($rows);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>Wide grid</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <script src="/vendor/jquery/jquery.min.js" defer></script>
    <script src="/vendor/bootstrap/js/bootstrap.bundle.min.js" defer></script>
    <?= Assets::tags('/assets') ?>
</head>
<body>
<main class="container py-3">
    <h1>Wide grid</h1>
    <?= $grid->render() ?>
    <?= $narrow->render() ?>
</main>
</body>
</html>
