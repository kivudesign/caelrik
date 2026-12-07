<?php

/**
 * Order 1042 and its tracking, for the Timeline page (pages/timeline.php),
 * included by index.php after session_start(). Its steps follow the time since it was placed,
 * kept in the session (order-steps.php).
 *
 *   POST /orders/1042         places it (CSRF checked): 202 {"message", "timeline": {"id",
 *                             "url", "refresh", "events"}}, which shows the first step at
 *                             once and makes the page's Timeline follow the order (action.js)
 *   GET  /orders/1042/events  its steps: {"events": [...], "done": true once delivered},
 *                             asked every second by the Timeline (Timeline::url())
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Timeline;
use Caelrik\Ui\Data\TimelineEvent;

/** @var string $path */

/** @var array{at: array<string, int>, events: Closure(?float): array{0: list<TimelineEvent>, 1: bool}} $orderSteps */
$orderSteps = require __DIR__ . '/order-steps.php';

// Seconds since the order was placed, or null.
$orderSeconds = static fn (): ?float => isset($_SESSION['order'])
    ? microtime(true) - (float) $_SESSION['order']
    : null;

// The order's timeline, as the page shows it now: it follows the order while it goes on.
$orderTimeline = static function () use ($orderSteps, $orderSeconds): Timeline {
    [$events, $delivered] = ($orderSteps['events'])($orderSeconds());
    $timeline = Timeline::make('order-timeline')->label('Order 1042')->headingLevel(3)->dateFormat('H:i:s')
        ->add(...$events);

    return $orderSeconds() !== null && !$delivered ? $timeline->url('/orders/1042/events')->refresh(1) : $timeline;
};

if ($path === '/orders/1042' || $path === '/orders/1042/events') {
    header('Cache-Control: no-store');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($path === '/orders/1042' && $method === 'POST') {
        if (!hash_equals($_SESSION['csrf'], (string) ($_POST['_token'] ?? ''))) {
            http_response_code(419);
            exit('Invalid CSRF token.');
        }
        $_SESSION['order'] = microtime(true);
        // Saved and closed now: the session is locked while it is open, and every other request
        // of this visitor (another page, another tab) would wait for this one.
        session_write_close();
        // Sent without JavaScript: the page, which shows the order where it is.
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
            header('Location: /timeline', true, 303);
            exit;
        }
        $timeline = $orderTimeline();
        http_response_code(202);
        header('Content-Type: application/json');
        echo json_encode([
            'message' => 'Order 1042 is placed.',
            'timeline' => [
                'id' => 'order-timeline',
                'url' => '/orders/1042/events',
                'refresh' => 1,
                'events' => $timeline->answer(($orderSteps['events'])(0.0)[0])['events'],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($path === '/orders/1042/events' && $method === 'GET') {
        [$events, $delivered] = ($orderSteps['events'])($orderSeconds());
        session_write_close();
        header('Content-Type: application/json');
        echo json_encode(
            $orderTimeline()->answer($events, $delivered),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
        exit;
    }
    http_response_code(405);
    exit;
}

$orderButton = Action::request('order', 'Place the order', '/orders/1042')
    ->variant('primary')->solid()->icon('bag-check')->csrf($_SESSION['csrf']);
