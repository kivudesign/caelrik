<?php

use Caelrik\Ui\Components\Tabs;
use Caelrik\Ui\Support\Html;

// The same three panels, four ways.
$settings = Html::raw('<p class="mb-0">Its name, its members and <strong>who can see it</strong>.</p>');
$panels = static fn (Tabs $tabs): Tabs => $tabs
    ->tab('overview', 'Overview', 'What the project is, and who works on it.', icon: 'house')
    ->tab('activity', 'Activity', 'The latest changes, newest first.', icon: 'clock-history')
    ->tab('settings', 'Settings', $settings, icon: 'gear');

return [
    // Pills across the width, all as wide as each other.
    $panels(Tabs::make('project-justified')->label('Project, justified pills')->style('pills')->justified()),
    // An underline, centered.
    $panels(Tabs::make('project-centered')->label('Project, centered underline')->style('underline')->align('center')),
    // Pills in a column beside their panels: Up and Down move between them.
    $panels(Tabs::make('project-vertical')->label('Project, vertical pills')->style('pills')->vertical()),
    // Tabs in a column, the selected one open towards its panel.
    $panels(Tabs::make('project-vertical-tabs')->label('Project, vertical tabs')->vertical()),
];
