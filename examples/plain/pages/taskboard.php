<?php

/**
 * The Task board page: the same board three ways (taskboard.php), from a read-only board to one
 * where cards and columns are added. A change made in one board shows in the others.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Card;
use Caelrik\Ui\Support\Html;

/** @var Caelrik\Ui\Components\TaskBoard $boardSimple */
/** @var Caelrik\Ui\Components\TaskBoard $boardMoves */
/** @var Caelrik\Ui\Components\TaskBoard $board */

// A card for each way: its title, what it shows and the code that makes it.
$pageCase = static fn (
    string $id,
    string $title,
    string $how,
    string $code,
    string|Stringable $content,
): string => Card::make($id)
    ->addClass('mb-4')
    ->title($title, 2)
    ->body(Html::raw(
        Html::tag('p', ['class' => 'small text-body-secondary'], $how)
        . Html::tag('pre', ['class' => 'small'], Html::tag('code', [], Html::escape($code)))
        . $content,
    ))
    ->render();

$pageReset = Html::tag(
    'form',
    ['method' => 'post', 'action' => '/board/reset', 'class' => 'mt-3'],
    Html::tag('input', ['type' => 'hidden', 'name' => '_token', 'value' => $_SESSION['csrf']])
        . Html::tag('button', [
            'type' => 'submit',
            'class' => 'btn btn-sm btn-outline-secondary caelrik-action-button',
        ], 'Start again'),
);

$pageCards = $pageCase(
    'example-board-simple',
    'Read only',
    'The columns and their cards, from database rows. Without moveUrl(), nothing moves.',
    "TaskBoard::make('board-simple')->label('Release, read only')\n"
        . "    ->columns(\$columns)\n    ->cards(\$cards)->description('summary')->meta('owner');",
    $boardSimple,
) . $pageCase(
    'example-board-moves',
    'Cards that move',
    'Drag a card, or focus it and press Space, the arrow keys, then Space again. Each card\'s Move button '
        . 'works too, also without JavaScript. In progress takes 3 cards at most.',
    "TaskBoard::make('board-moves')->label('Release, cards that move')\n"
        . "    ->columns(\$columns)->cards(\$cards)\n"
        . "    ->moveUrl('/board/cards/{id}/move')\n    ->csrf(\$token);",
    $boardMoves,
) . $pageCase(
    'example-board-edit',
    'With Add a card and Add a column',
    'Add a card at the bottom of a column, or a column after the others, with a limit or none. The '
        . 'changes are kept in the session, and show in the boards above.',
    "TaskBoard::make('board')->label('Release, editable')\n"
        . "    ->columns(\$columns)->cards(\$cards)\n"
        . "    ->moveUrl('/board/cards/{id}/move')\n"
        . "    ->createUrl('/board/cards')\n    ->columnUrl('/board/columns')\n    ->csrf(\$token);",
    Html::raw($board . $pageReset),
);

return [
    'lead' => 'The same board, kept in the session, three ways: from a read-only board to one where cards and '
        . 'columns are added. The code is in examples/plain/taskboard.php.',
    'content' => Html::raw($pageCards),
];
