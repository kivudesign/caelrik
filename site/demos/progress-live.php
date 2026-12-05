<?php

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Progress;
use Caelrik\Ui\Support\Html;

// A progress that follows an operation: the button's answer names it and its URL, and it asks
// that URL every second until the operation is done. The demo's answers come from the browser
// (demo-api/progress/, in runtime.js): the operation is a timer.
return [
    Html::raw(Html::tag('div', ['class' => 'mb-3'], (string) Action::request(
        'export',
        'Export the members',
        '/demo-api/progress/report-progress',
    )->variant('primary')->solid()->icon('download'))),
    Progress::make('report-progress')->label('Members report')->value(0)->max(12)->showValue()->size('lg')
        ->status('Not started.'),
];
