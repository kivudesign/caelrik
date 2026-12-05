<?php

/**
 * Tabs: the documentation's demo, tabs with icons that remember the selected one in the
 * address (ui.php), then each look, with the code that makes it: pills across the width, a
 * centered underline, and vertical pills and tabs.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Support\Html;

/** @var Caelrik\Ui\Components\Tabs $tabs */
/** @var Closure(string): list<mixed> $pageDemoComponents */

// A card for each look: its title, what it shows, the code that makes it and the tabs.
$pageLook = static fn (
    string $id,
    string $title,
    string $how,
    string $code,
    string|Stringable $look,
): string => Html::tag(
    'div',
    ['class' => 'col-xl-6'],
    (string) Card::make($id)->addClass('h-100')->title($title, 2)->body(Html::raw(
        Html::tag('p', ['class' => 'small text-body-secondary'], $how)
        . Html::tag('pre', ['class' => 'small'], Html::tag('code', [], Html::escape($code)))
        . $look,
    )),
);

// The documentation's demos of each look (site/demos/tabs-*.php).
[$justified] = $pageDemoComponents('tabs-justified');
[$centered] = $pageDemoComponents('tabs-centered');
[$verticalPills] = $pageDemoComponents('tabs-vertical');
[$verticalTabs] = $pageDemoComponents('tabs-vertical-tabs');

return [
    'lead' => 'Tabs moved through with the arrow keys, Home and End, with text or HTML in each panel: as tabs, '
        . 'pills or an underline, across the width, centered, or in a column beside their panels.',
    'content' => Html::raw(Html::tag('div', ['class' => 'row g-4'], Html::tag(
        'div',
        ['class' => 'col-lg-6'],
        (string) Card::make('tabs-plain')->addClass('h-100')->title('Account settings', 2)
            ->body($pageDemoComponents('tabs')[0]),
    ) . Html::tag(
        'div',
        ['class' => 'col-lg-6'],
        (string) Card::make('tabs-card')->addClass('h-100')->title('With icons, remembered in the address', 2)
            ->body(Html::raw('<p>Choose a tab, then reload the page: the address keeps it (<code>#forms</code>).</p>'
                . $tabs)),
    ) . $pageLook(
        'tabs-justified',
        'Pills across the width',
        'justified(): every tab as wide as the others. fill() makes each as wide as its label needs.',
        "Tabs::make('project')->label('Project')\n    ->style('pills')->justified()",
        $justified,
    ) . $pageLook(
        'tabs-centered',
        'A centered underline',
        "align('center') or align('end'): where the tabs sit in their row.",
        "Tabs::make('project')->label('Project')\n    ->style('underline')->align('center')",
        $centered,
    ) . $pageLook(
        'tabs-vertical-pills',
        'Vertical pills',
        'vertical(): a column beside the panels; Up and Down move between the tabs. On a narrow screen the '
            . 'panels go under the column.',
        "Tabs::make('project')->label('Project')\n    ->style('pills')->vertical()",
        $verticalPills,
    ) . $pageLook(
        'tabs-vertical-tabs',
        'Vertical tabs',
        'The selected tab opens towards its panel. The underline style turns on its side too.',
        "Tabs::make('project')->label('Project')\n    ->vertical()",
        $verticalTabs,
    ))),
];
