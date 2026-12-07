<?php

use Caelrik\Ui\Components\ListView;
use Caelrik\Ui\Support\Html;

// Pictures in a list: each row holds its picture's URL ('photo'), and what the picture shows
// ('photoAlt'). A row without a URL, or with a URL that is not relative, http or https, has
// no picture; its item is laid out without one.
$trips = [
    ['id' => 1, 'title' => 'Lake Kivu', 'summary' => 'A week by the water, with boat trips at dawn.',
        'days' => '7 days', 'price' => '$1,250', 'photo' => '../images/carousel/lake.svg',
        'photoAlt' => 'Lake Kivu at dawn, hills behind the water'],
    ['id' => 2, 'title' => 'The green hills', 'summary' => 'Walks from village to village, tea on the way.',
        'days' => '5 days', 'price' => '$890', 'photo' => '../images/carousel/hills.svg',
        'photoAlt' => 'Green hills under a blue sky'],
    ['id' => 3, 'title' => 'The city at night', 'summary' => 'Markets, music and the lights of the bay.',
        'days' => '3 days', 'price' => '$540', 'photo' => '../images/carousel/city.svg',
        'photoAlt' => 'A city at night, with lit windows'],
    ['id' => 4, 'title' => 'A trip of your own', 'summary' => 'Tell us where; we plan it with you.',
        'days' => 'Any length', 'price' => 'On request', 'photo' => null, 'photoAlt' => null],
];

return [
    Html::raw('<h2 class="h5">Cards: the picture across the top</h2>'),
    ListView::make('trips')
        ->label('Trips')
        ->layout('cards', 2)
        ->title('title')
        ->link('?trip={id}')
        ->description('summary')
        ->meta('days', 'price')
        ->image('photo', 'photoAlt')
        ->pageSize(4)
        ->rows($trips),
    Html::raw('<h2 class="h5 mt-4">A list: a square thumbnail, decorative</h2>'),
    // The title says what each picture shows: the thumbnail is decorative (alt="").
    ListView::make('places')
        ->label('Places')
        ->title('title')
        ->description('summary')
        ->image('photo')
        ->pageSize(4)
        ->rows($trips),
];
