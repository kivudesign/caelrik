<?php

/**
 * Periods on charts, included by server.php (GET /chart-periods?mode=…): one chart loads its
 * data from its endpoint (url()), the other is updated from this page (ajax()); a link updates
 * a paragraph (Action::ajax()). Each answer renders the page for the query asked for.
 */

declare(strict_types=1);

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\Action;

$mode = ($_GET['mode'] ?? '') === 'dark' ? 'dark' : 'light';
$charts = (require __DIR__ . '/chart-periods-charts.php')($_GET);
$step = max(1, (int) ($_GET['step'] ?? 1));
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= $mode ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>Chart periods (<?= $mode ?>)</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <?= Assets::tags('/assets') ?>
</head>
<body>
<main class="container py-3">
    <h1>Chart periods</h1>
    <div class="row">
        <div class="col-6"><?= $charts['sales'] ?></div>
        <div class="col-6"><?= $charts['visits'] ?></div>
    </div>
    <p id="step" data-caelrik-updated="Step <?= $step ?>">Step <?= $step ?></p>
    <?= Action::link('next', 'Next step', '?step=' . ($step + 1) . '&mode=' . $mode)->ajax('step') ?>
</main>
</body>
</html>
