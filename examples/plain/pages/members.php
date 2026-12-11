<?php

/**
 * The Members page (members.php): a grid of records, with New member, Edit and Delete.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Support\Html;

/** @var Caelrik\Ui\Components\Grid $members */
/** @var Caelrik\Ui\Components\Action $newMember */

$reset = Html::tag(
    'form',
    ['method' => 'post', 'action' => '/members/reset', 'class' => 'd-inline'],
    Html::tag('input', ['type' => 'hidden', 'name' => '_token', 'value' => $_SESSION['csrf']])
        . Html::tag('button', [
            'type' => 'submit',
            'class' => 'btn btn-sm btn-outline-secondary caelrik-action-button',
        ], 'Start again'),
);

// A row action reloads the grid by itself; New member is outside it, so the page does.
$reload = <<<'HTML'
    <script>
    document.addEventListener('caelrik:action', (event) => {
      if (event.detail.ok && event.detail.name === 'new-member') {
        document.getElementById('members').caelrik?.ajax.reload();
      }
    });
    </script>
    HTML;

return [
    'lead' => 'An admin page for records: add a member, change one with Edit, delete one. Each form is checked '
        . 'by the browser, then by the server; try an address another member already has.',
    'content' => Html::raw(Card::make('members-card')
        ->body(Html::raw(
            Html::tag('div', ['class' => 'd-flex flex-wrap gap-2 align-items-center mb-3'], $newMember
                . Html::tag('span', ['class' => 'ms-auto'], $reset))
            . $members,
        ))
        ->footer(Html::raw(
            'The members are kept in your session. The '
            . '<a href="https://kivudesign.github.io/caelrik/guide/recipes/admin-page">recipe</a> explains this page.',
        ))
        . $reload),
];
