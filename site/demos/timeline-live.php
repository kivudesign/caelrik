<?php

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Timeline;
use Caelrik\Ui\Support\Html;

// A timeline that follows an order: the button's answer shows the first step and names the
// timeline's URL, which it asks every second until the order is delivered. Each step has a
// key, so each answer updates it in place. The demo's answers come from the browser
// (demo-api/orders/, in runtime.js): the order is a timer.
return [
    Html::raw(Html::tag('div', ['class' => 'mb-4'], (string) Action::request(
        'order',
        'Place the order',
        '/demo-api/orders/1042',
    )->variant('primary')->solid()->icon('bag-check'))),
    Timeline::make('order-timeline')->label('Order 1042')->headingLevel(3)
        ->event('Ordered', 'Not yet', 'Waiting for your order.', 'secondary', icon: 'bag-check', key: 'ordered')
        ->event('Packed', 'Not yet', 'Packed within the day.', 'secondary', icon: 'box-seam', key: 'packed')
        ->event('Shipped', 'Not yet', 'Shipped by courier.', 'secondary', icon: 'truck', key: 'shipped')
        ->event('Out for delivery', 'Not yet', 'Delivered within two days.', 'secondary', icon: 'geo-alt', key: 'out')
        ->event('Delivered', 'Not yet', color: 'secondary', icon: 'house-check', key: 'delivered'),
];
