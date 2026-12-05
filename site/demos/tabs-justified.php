<?php

use Caelrik\Ui\Components\Tabs;

// Pills across the width, all as wide as each other. fill() makes each as wide as its label.
return Tabs::make('project-justified')
    ->label('Project')
    ->style('pills')
    ->justified()
    ->tab('overview', 'Overview', 'What the project is, and who works on it.', icon: 'house')
    ->tab('activity', 'Activity', 'The latest changes, newest first.', icon: 'clock-history')
    ->tab('settings', 'Settings', 'Its name, its members and who can see it.', icon: 'gear');
