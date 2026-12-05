<?php

use Caelrik\Ui\Components\Tabs;

// Tabs in a column: the selected one opens towards its panel. style('underline') puts the
// line on the panels' side.
return Tabs::make('project-vertical-tabs')
    ->label('Project')
    ->vertical()
    ->tab('overview', 'Overview', 'What the project is, and who works on it.', icon: 'house')
    ->tab('activity', 'Activity', 'The latest changes, newest first.', icon: 'clock-history')
    ->tab('settings', 'Settings', 'Its name, its members and who can see it.', icon: 'gear');
