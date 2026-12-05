<?php

use Caelrik\Ui\Components\Tabs;
use Caelrik\Ui\Support\Html;

// A string is escaped text; Html::raw() (or another component) is inserted as HTML.
$settings = Html::raw('<p class="mb-0">Its name, its members and <strong>who can see it</strong>.</p>');

// Pills in a column beside their panels: Up and Down move between them. Where there is no
// room beside the column, the panels go under it.
return Tabs::make('project-vertical')
    ->label('Project')
    ->style('pills')
    ->vertical()
    ->tab('overview', 'Overview', 'What the project is, and who works on it.', icon: 'house')
    ->tab('activity', 'Activity', 'The latest changes, newest first.', icon: 'clock-history')
    ->tab('settings', 'Settings', $settings, icon: 'gear');
