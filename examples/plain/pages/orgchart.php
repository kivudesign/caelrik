<?php

/**
 * The Org chart page: the same company four ways (orgchart.php), from the simplest chart to an
 * editable one. A change made in the editable chart shows in the others.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Support\Html;

/** @var Caelrik\Ui\Components\OrgChart $companySimple */
/** @var Caelrik\Ui\Components\OrgChart $companySearch */
/** @var Caelrik\Ui\Components\OrgChart $companyLarge */
/** @var Caelrik\Ui\Components\OrgChart $company */

// A card for each way: its title, what it shows and the code that makes it.
$pageCase = static fn (
    string $id,
    string $title,
    string $how,
    string $code,
    string|Stringable $chart,
): string => Card::make($id)
    ->addClass('mb-4')
    ->title($title, 2)
    ->body(Html::raw(
        Html::tag('p', ['class' => 'small text-body-secondary'], $how)
        . Html::tag('pre', ['class' => 'small'], Html::tag('code', [], Html::escape($code)))
        . $chart,
    ))
    ->render();

$pageReset = Html::tag(
    'form',
    ['method' => 'post', 'action' => '/people/reset', 'class' => 'mt-3'],
    Html::tag('input', ['type' => 'hidden', 'name' => '_token', 'value' => $_SESSION['csrf']])
        . Html::tag('button', [
            'type' => 'submit',
            'class' => 'btn btn-sm btn-outline-secondary caelrik-action-button',
        ], 'Start again'),
);

$pageCards = $pageCase(
    'example-orgchart-simple',
    'Simple',
    'Everyone, from database rows. Nested lists drawn as a tree: it needs no JavaScript.',
    "OrgChart::make('company-simple')->label('Company')\n    ->fromRows(\$people);",
    $companySimple,
) . $pageCase(
    'example-orgchart-search',
    'With a search and controls',
    'Type a name or a job title, then press Enter to go from one person to the next. Show or hide every '
        . 'team, or one team alone (the magnifier). Click a person to choose them.',
    "OrgChart::make('company-search')->label('Company, with a search')\n    ->fromRows(\$people)\n"
        . "    ->search()->controls()->selectable();",
    Html::raw($companySearch
        . '<p id="company-search-chosen" class="small text-body-secondary mb-0" aria-live="polite">'
        . 'Nobody chosen yet.</p><script>document.getElementById("company-search").addEventListener("caelrik:select", '
        . 'function (event) { document.getElementById("company-search-chosen").textContent = "Chosen: " '
        . '+ event.detail.name + "."; });</script>'),
) . $pageCase(
    'example-orgchart-large',
    'Teams loaded when opened',
    'For a large organization: the page holds the first two levels, and each deeper team is loaded from '
        . '/people/{id}/team the first time it is opened.',
    "OrgChart::make('company-large')->label('Company, team by team')\n"
        . "    ->fromRows(\$firstLevels, teamSize: 'team_size')\n"
        . "    ->teamUrl('/people/{id}/team');",
    $companyLarge,
) . $pageCase(
    'example-orgchart-edit',
    'With an Add a person button',
    'Add a person under a manager; the pencil on a person changes them, and Reports to moves them with their '
        . 'team; Remove (in the same form, after a confirmation) gives their team to their manager. '
        . 'The changes are kept in the session, and show in the charts above.',
    "OrgChart::make('company')->label('Company, editable')\n    ->fromRows(\$people)\n"
        . "    ->createUrl('/people')\n    ->updateUrl('/people/{id}')\n    ->deleteUrl('/people/{id}')\n"
        . "    ->csrf(\$token);",
    Html::raw($company . $pageReset),
);

return [
    'lead' => 'The same company, kept in the session, four ways: from the simplest chart to an editable one. '
        . 'The code is in examples/plain/orgchart.php.',
    'content' => Html::raw($pageCards),
];
