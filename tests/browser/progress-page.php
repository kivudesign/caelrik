<?php

/**
 * Progress that follows operations, included by server.php (GET /progress?mode=…): a button
 * starts an operation (POST /progress/jobs), whose answer names the bar that follows it; the
 * bar asks GET /progress/job, which moves on a quarter at each call, until it is done. The test
 * makes a circle follow an endpoint that fails (Caelrik.trackProgress()), and moves another
 * with Caelrik.updateProgress().
 */

declare(strict_types=1);

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Progress;

$mode = ($_GET['mode'] ?? '') === 'dark' ? 'dark' : 'light';
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= $mode ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>Progress (<?= $mode ?>)</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <?= Assets::tags('/assets') ?>
</head>
<body>
<main class="container py-3">
    <h1>Progress</h1>
    <p><?= Action::request('export', 'Export the report', '/progress/jobs')->variant('primary')->solid() ?></p>
    <?= Progress::make('job')->label('Report')->value(0)->showValue()->status('Not started.') ?>
    <div class="d-flex gap-4 mt-4">
        <?= Progress::make('broken')->label('Import')->circle()->showValue()->status('Not started.') ?>
        <?= Progress::make('manual')->label('Upload')->value(0)->max(40)->circle()->showValue() ?>
    </div>
</main>
</body>
</html>
