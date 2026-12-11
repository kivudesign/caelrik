<?php

/**
 * Components an action refreshes (Action::refreshes()), included by server.php (GET /refresh):
 * a server-side grid, a gauge and a chart with url(). The tests answer their endpoints.
 */

declare(strict_types=1);

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Chart;
use Caelrik\Ui\Components\Gauge;
use Caelrik\Ui\Components\Grid;

$items = Grid::make('items')->caption('Items')->url('/refresh/items')->column('name', 'Name');
$load = Gauge::make('load')->label('Load')->value(10)->url('/refresh/gauge');
$counts = Chart::make('counts')->type('bar')->title('Counts')->url('/refresh/chart')
    ->texts(['loadFailed' => 'No counts for now.', 'retry' => 'Ask again']);
$add = Action::request('add', 'Add an item', '/refresh/add')->refreshes('items', 'load');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>Refresh</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <script src="/vendor/jquery/jquery.min.js" defer></script>
    <script src="/vendor/bootstrap/js/bootstrap.bundle.min.js" defer></script>
    <?= Assets::tags('/assets') ?>
</head>
<body>
<main class="container py-3">
    <h1>Refresh</h1>
    <?= $add ?>
    <?= $items ?>
    <?= $load ?>
    <?= $counts ?>
</main>
</body>
</html>
