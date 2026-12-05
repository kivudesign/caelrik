<?php

/**
 * Progress that follows operations on the server (jobs.php): a button starts one, its answer
 * names the progress that follows it, and the progress asks the operation where it is every
 * second until it is done or has failed. Reload the page while one runs: it goes on from there.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Components\Progress;
use Caelrik\Ui\Support\Html;

/** @var Closure(string, string, Progress): array{0: Caelrik\Ui\Components\Action, 1: Progress} $jobControls */

[$exportButton, $exportProgress] = $jobControls(
    'export',
    'Export the members',
    Progress::make('export-progress')->label('Members report')->showValue()->size('lg'),
);
[$importButton, $importProgress] = $jobControls(
    'import',
    'Import the contacts',
    Progress::make('import-progress')->label('Contacts')->circle()->showValue()->size('lg'),
);

$job = static fn (string $id, string $title, string $about, string $button, string $progress): string => Html::tag(
    'div',
    ['class' => 'col-lg-6'],
    (string) Card::make($id)->addClass('h-100')->title($title, 2)->body(Html::raw(
        Html::tag('p', ['class' => 'text-body-secondary'], $about)
        . Html::tag('div', ['class' => 'mb-3'], $button)
        . $progress,
    )),
);

$answer = <<<'JSON'
    {"value": 3, "max": 12, "status": "Writing page 4 of 12", "state": "running"}
    JSON;

return [
    'lead' => 'Operations that go on on the server, followed as they run: each progress asks its operation '
        . 'where it is, says its status, and stops once it is done or has failed.',
    'content' => Html::raw(Html::tag('div', ['class' => 'row g-4'], $job(
        'job-export',
        'A report, page by page',
        'The export writes twelve pages in about eight seconds. The bar follows it, and its status line says '
            . 'which page it is on.',
        (string) $exportButton,
        (string) $exportProgress,
    ) . $job(
        'job-import',
        'An import that stops',
        'The import reads five hundred rows, until one it cannot read: the circle turns red and says why.',
        (string) $importButton,
        (string) $importProgress,
    ) . Html::tag('div', ['class' => 'col-12'], (string) Card::make('job-answer')->title('What the server answers', 2)
        ->body(Html::raw(
            '<p>The button\'s request answers '
            . '<code>{"progress": {"id": "export-progress", "url": "/jobs/export"}}</code>: '
            . 'the progress then asks <code>/jobs/export</code> every second.</p>'
            . Html::tag('pre', ['class' => 'small mb-0'], Html::tag('code', [], Html::escape($answer))),
        ))))),
];
