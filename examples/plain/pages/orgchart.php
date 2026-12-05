<?php

/**
 * The Org chart page: an editable chart with real endpoints (orgchart.php).
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Support\Html;

/** @var Caelrik\Ui\Components\OrgChart $company */

$pageReset = Html::tag(
    'form',
    ['method' => 'post', 'action' => '/people/reset', 'class' => 'mt-3'],
    Html::tag('input', ['type' => 'hidden', 'name' => '_token', 'value' => $_SESSION['csrf']])
        . Html::tag('button', ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-secondary'], 'Start again'),
);

$pageHow = '<ul class="small mb-3">'
    . '<li><strong>Find</strong>: type a name or a job title, then press Enter to go from one person to the next.</li>'
    . '<li><strong>Teams</strong>: the number on a manager opens their team (the deeper ones are loaded then); '
    . 'the magnifier shows their team alone.</li>'
    . '<li><strong>Add</strong>: the Add a person button. <strong>Change, move</strong>: the pencil on a person; '
    . 'choose another manager under Reports to to move them, with their team. <strong>Remove</strong>: '
    . 'in the same form, after a confirmation; their team goes to their manager.</li>'
    . '</ul>';

return [
    'lead' => 'A company saved in the session: find people, open teams, and add, change, move and remove people '
        . '(the code is in examples/plain/orgchart.php).',
    'content' => Card::make('example-company')->body(Html::raw($pageHow . $company . $pageReset)),
];
