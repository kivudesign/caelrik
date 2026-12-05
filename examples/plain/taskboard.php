<?php

/**
 * The task boards of the Task board page, included by index.php after session_start(). The
 * columns and the cards are kept in the session, as database tables would hold them: columns
 * (key, label, limit) and cards (id, status, title, summary, owner), in order. The page shows
 * them three ways (pages/taskboard.php): a read-only board, a board whose cards move, and a
 * board where cards and columns are added. Endpoints:
 *
 *   POST /board/cards/{id}/move   _method PATCH: a card moved (TaskBoard::cardMove())
 *   POST /board/cards             a new card (TaskBoard::newCard())
 *   POST /board/columns           a new column (TaskBoard::newColumn())
 *   POST /board/reset             the sample board again
 *
 * Each change checks the CSRF token and saves. A move answers the script with JSON; a new card
 * or column redirects back to /task-board (303): the page draws the board again, and its script
 * puts it in place. A refused change answers the script with a 422 and its message, and a page
 * sent without JavaScript with a flash message.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\TaskBoard;
use Caelrik\Ui\Data\InvalidBoardChange;
use Caelrik\Ui\Data\InvalidCardMove;

/** @var string $path */

const BOARD_SAMPLE = [
    'columns' => [
        'todo' => ['label' => 'To do', 'limit' => null],
        'doing' => ['label' => 'In progress', 'limit' => 3],
        'done' => ['label' => 'Done', 'limit' => null],
    ],
    'cards' => [
        ['id' => 1, 'status' => 'todo', 'title' => 'Write the release notes', 'summary' => null, 'owner' => 'Ada'],
        ['id' => 2, 'status' => 'todo', 'title' => 'Translate the labels', 'summary' => 'French and Swahili.',
            'owner' => 'Grace'],
        ['id' => 3, 'status' => 'doing', 'title' => 'Keyboard moves', 'summary' => null, 'owner' => 'Alan'],
        ['id' => 4, 'status' => 'doing', 'title' => 'Dark mode contrast', 'summary' => null, 'owner' => 'Ada'],
        ['id' => 5, 'status' => 'done', 'title' => 'Card markup', 'summary' => null, 'owner' => 'Alan'],
    ],
    'next' => 6,
];

if (!isset($_SESSION['board'])) {
    $_SESSION['board'] = BOARD_SAMPLE;
}

// A board of the session's columns and cards; each use case adds its own options.
$sessionBoard = static fn (string $id, string $label): TaskBoard => TaskBoard::make($id)->label($label)
    ->columns($_SESSION['board']['columns'])
    ->cards($_SESSION['board']['cards'])
    ->description('summary')
    ->meta('owner');

// 1. Read only: the columns and their cards, without moves.
$boardSimple = $sessionBoard('board-simple', 'Release, read only');

// 2. Moves: drag a card, move it from the keyboard, or with its Move button.
$boardMoves = $sessionBoard('board-moves', 'Release, cards that move')
    ->moveUrl('/board/cards/{id}/move')
    ->csrf($_SESSION['csrf']);

// 3. Add a card in each column, and Add a column.
$editableBoard = static fn (): TaskBoard => $sessionBoard('board', 'Release, editable')
    ->moveUrl('/board/cards/{id}/move')
    ->createUrl('/board/cards')
    ->columnUrl('/board/columns')
    ->csrf($_SESSION['csrf']);
$board = $editableBoard();

if (preg_match('~^/board/(cards(?:/(\d+)/move)?|columns|reset)$~', $path, $route) === 1) {
    $token = (string) ($_POST['_token'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
    $script = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    // A change is checked against the whole board.
    $checked = $editableBoard();

    try {
        if ($route[1] === 'reset') {
            $_SESSION['board'] = BOARD_SAMPLE;
        } elseif ($route[1] === 'cards') {
            $new = $checked->newCard($_POST);
            $_SESSION['board']['cards'][] = [
                'id' => $_SESSION['board']['next']++,
                'status' => $new->column,
                'title' => $new->title,
                'summary' => $new->description,
                'owner' => null,
            ];
        } elseif ($route[1] === 'columns') {
            $new = $checked->newColumn($_POST);
            $_SESSION['board']['columns'][$new->key] = ['label' => $new->label, 'limit' => $new->limit];
        } else {
            // A move: the card leaves its place and goes to its column, at its position (last
            // without one). A full column takes no more cards.
            $id = (int) $route[2];
            $cards = $_SESSION['board']['cards'];
            $index = array_search($id, array_column($cards, 'id'), true);
            if ($index === false) {
                http_response_code(404);
                exit('Unknown card.');
            }
            $move = $checked->cardMove($_POST);
            $card = $cards[$index];
            array_splice($cards, $index, 1);
            $limit = $_SESSION['board']['columns'][$move->column]['limit'];
            $inColumn = array_keys(array_filter(
                $cards,
                static fn (array $other): bool => $other['status'] === $move->column,
            ));
            if ($card['status'] !== $move->column && $limit !== null && count($inColumn) >= $limit) {
                throw new InvalidCardMove($_SESSION['board']['columns'][$move->column]['label'] . ' is full.');
            }
            $card['status'] = $move->column;
            $at = $move->position === null || $move->position >= count($inColumn)
                ? ($inColumn === [] ? count($cards) : end($inColumn) + 1)
                : $inColumn[$move->position];
            array_splice($cards, $at, 0, [$card]);
            $_SESSION['board']['cards'] = $cards;
            if ($script) {
                header('Content-Type: application/json');
                echo json_encode(['message' => 'Moved.']);
                exit;
            }
        }
    } catch (InvalidBoardChange | InvalidCardMove $error) {
        // The board's script sends X-Requested-With: the card goes back, or the form stays open,
        // and says why.
        if ($script) {
            http_response_code(422);
            header('Content-Type: application/json');
            echo json_encode($error->toArray());
            exit;
        }
        $_SESSION['flash']['danger'][] = $error->getMessage();
    }

    header('Location: /task-board', true, 303);
    exit;
}
