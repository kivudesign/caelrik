<?php

/**
 * Live timelines, included by server.php (GET /timeline-live?mode=…): a button places an order
 * (POST /timeline-live/orders), whose answer shows its first step and makes the timeline follow
 * it; the timeline asks GET /timeline-live/order/{id}, which reaches one more step at each call,
 * until it is delivered. An activity feed, newest first, takes events from the page's script
 * (Caelrik.updateTimeline()), and the test makes it follow an endpoint that fails.
 */

declare(strict_types=1);

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Timeline;

$mode = ($_GET['mode'] ?? '') === 'dark' ? 'dark' : 'light';
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= $mode ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>Live timeline (<?= $mode ?>)</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <?= Assets::tags('/assets') ?>
</head>
<body>
<main class="container py-3">
    <h1>Live timeline</h1>
    <p><?= Action::request('order', 'Place the order', '/timeline-live/orders')->variant('primary')->solid() ?></p>
    <h2>Order</h2>
    <?= Timeline::make('order')->label('Order 1042')->headingLevel(3)
        ->event('Ordered', 'Not yet', color: 'secondary', icon: 'bag-check', key: 'ordered')
        ->event('Shipped', 'Not yet', color: 'secondary', icon: 'truck', key: 'shipped')
        ->event('Delivered', 'Not yet', color: 'secondary', icon: 'house-check', key: 'delivered') ?>
    <h2>Activity</h2>
    <?= Timeline::make('activity')->label('Activity')->newestFirst()->limit(3)
        ->event('Ada signed in', 'Today', icon: 'person', key: 'a1') ?>
</main>
</body>
</html>
