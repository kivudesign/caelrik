<?php

use Caelrik\Ui\Components\Tabs;

// An underline, centered in its row: align('center'), or align('end').
return Tabs::make('project-centered')
    ->label('Project')
    ->style('underline')
    ->align('center')
    ->tab('overview', 'Overview', 'What the project is, and who works on it.', icon: 'house')
    ->tab('activity', 'Activity', 'The latest changes, newest first.', icon: 'clock-history')
    ->tab('settings', 'Settings', 'Its name, its members and who can see it.', icon: 'gear');
