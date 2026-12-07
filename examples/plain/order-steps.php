<?php

/**
 * The steps of order 1042, for the Timeline page's order (orders.php). 'events' says where the
 * order is, a number of seconds after it was placed (null: not placed yet): its events
 * (TimelineEvent), and whether it is delivered; 'at' is when each step is reached. A real
 * application reads them from its database or its carrier.
 *
 * The documentation's static copy of this example answers from the same steps
 * (site/demos/example/build.php).
 */

declare(strict_types=1);

use Caelrik\Ui\Data\TimelineEvent;

return (static function (): array {
    // Seconds after the order, key, title, icon, what happened, what is expected.
    $steps = [
        [0, 'ordered', 'Ordered', 'bag-check', 'Paid by card: 3 items, $84.20.', 'Waiting for your order.'],
        [3, 'packed', 'Packed', 'box-seam', 'Two boxes, 2.4 kg.', 'Packed within the day.'],
        [6, 'shipped', 'Shipped', 'truck', 'Tracking number TR-1042.', 'Shipped by courier.'],
        [9, 'out', 'Out for delivery', 'geo-alt', 'On the morning round.', 'Delivered within two days.'],
        [12, 'delivered', 'Delivered', 'house-check', 'Signed for at the front door.', null],
    ];

    return [
        'at' => array_column($steps, 0, 1),
        /** @return array{0: list<TimelineEvent>, 1: bool} */
        'events' => static function (?float $seconds) use ($steps): array {
            $reached = -1;
            foreach ($steps as $index => [$at]) {
                if ($seconds !== null && $seconds >= $at) {
                    $reached = $index;
                }
            }
            $placed = microtime(true) - ($seconds ?? 0);
            $events = [];
            foreach ($steps as $index => [$at, $key, $title, $icon, $done, $expected]) {
                $events[] = $index <= $reached
                    ? new TimelineEvent(
                        $title,
                        (new DateTimeImmutable())->setTimestamp((int) round($placed + $at)),
                        $done,
                        color: $index === $reached ? 'primary' : 'success',
                        icon: $icon,
                        current: $index === $reached,
                        key: $key,
                    )
                    : new TimelineEvent($title, 'Not yet', $expected, color: 'secondary', icon: $icon, key: $key);
            }

            return [$events, $reached === count($steps) - 1];
        },
    ];
})();
