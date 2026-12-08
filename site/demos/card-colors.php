<?php

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Support\Html;

// Colors that say what a card is about: a warning to act on, a done task, a piece of news, a
// failure, and dark for what stands apart. The header holds the title; the footer and the border can follow its color.
$column = static fn (Card $card): string => Html::tag('div', ['class' => 'col'], (string) $card->addClass('h-100'));

return Html::raw(Html::tag('div', ['class' => 'row row-cols-1 row-cols-md-2 g-4'], implode('', [
    $column(Card::make('quota')
        ->title('Storage almost full', 2)
        ->subtitle('Team plan')
        ->header('warning', solid: true)
        ->border('warning')
        ->text('92% of 50 GB is used. New files will not be saved past 100%.')
        ->actions(Action::link('upgrade', 'Upgrade the plan', '#upgrade')->variant('warning'))
        ->footer('Checked 5 minutes ago')),
    $column(Card::make('backup')
        ->title('Nightly backup', 2)
        ->header('success')
        ->text('All 1,284 files were copied to the second site.')
        ->footer('Finished at 02:14, in 6 minutes', 'success')),
    $column(Card::make('release')
        ->title('New in this release', 2)
        ->subtitle('Release notes')
        ->header('primary', solid: true)
        ->link('#release-notes')
        ->text('Live timelines, icons on events, and pictures in list views.')
        ->footer('Read the notes')),
    $column(Card::make('payment')
        ->title('Payment refused', 2)
        ->header('danger')
        ->border('danger')
        ->text('The card ending in 4242 was refused by the bank.')
        ->actions(Action::link('card', 'Change the card', '#card')->variant('danger'))
        ->footer('The next attempt is on Monday.', 'danger', solid: true)),
    $column(Card::make('maintenance')
        ->title('Maintenance window', 2)
        ->subtitle('Scheduled')
        ->header('dark', solid: true)
        ->border('dark')
        ->text('The service is read-only on Sunday from 01:00 to 03:00.')
        ->footer('Planned by the operations team')),
    $column(Card::make('archive')
        ->title('Archived project', 2)
        ->header('dark')
        ->text('This project is closed: its files can be read, not changed.')
        ->footer('Archived on 1 December', 'dark')),
])));
