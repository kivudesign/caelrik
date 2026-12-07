<?php

/**
 * Timelines: the documentation's demo (markers, icons, a current step), then a timeline that
 * follows an order on the server (orders.php). The button places it; its answer shows the first
 * step and makes the timeline ask the order's steps every second, each with its icon, until it
 * is delivered. Reload the page while it goes on: it follows it from there.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Components\Timeline;
use Caelrik\Ui\Support\Html;

/** @var Closure(string): list<mixed> $pageDemoComponents */
/** @var Closure(): Timeline $orderTimeline */
/** @var Caelrik\Ui\Components\Action $orderButton */

$answer = <<<'JSON'
    {"events": [
      {"key": "packed",
       "title": "Packed",
       "time": "09:41:03",
       "datetime": "2026-12-07T09:41:03+00:00",
       "content": "Two boxes, 2.4 kg.",
       "color": "primary",
       "icon": "<svg …>",
       "current": true}
    ]}
    JSON;

return [
    'lead' => 'What happened, in order: an order\'s steps, a project\'s history; and an order followed as it '
        . 'goes, each step coming from the server with its icon.',
    'content' => Html::raw(
        (string) Card::make('timeline-demo')->addClass('mb-4')->body(Html::raw(implode('', array_map(
            Html::content(...),
            $pageDemoComponents('timeline'),
        ))))
        . Html::tag('div', ['class' => 'row g-4'], Html::tag(
            'div',
            ['class' => 'col-lg-6'],
            (string) Card::make('order-card')->addClass('h-100')->title('Order 1042, live', 2)->body(Html::raw(
                Html::tag('p', ['class' => 'text-body-secondary'], 'Place the order: it is packed, shipped and '
                    . 'delivered in about twelve seconds, and the timeline follows each step.')
                . Html::tag('div', ['class' => 'mb-4'], (string) $orderButton)
                . $orderTimeline(),
            )),
        ) . Html::tag('div', ['class' => 'col-lg-6'], (string) Card::make('order-answer')->addClass('h-100')
            ->title('What the server answers', 2)->body(Html::raw(
                '<p>The button\'s request answers <code>{"timeline": {"id": "order-timeline", "url": '
                . '"/orders/1042/events"}}</code>: the timeline then asks <code>/orders/1042/events</code> '
                . 'every second. An event whose key it shows is updated; <code>{"done": true}</code> stops it.</p>'
                . Html::tag('pre', ['class' => 'small mb-0'], Html::tag('code', [], Html::escape($answer))),
            )))),
    ),
];
