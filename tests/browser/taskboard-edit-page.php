<?php

/**
 * A task board where cards and columns are added, included by server.php: GET
 * /taskboard-edit/{name}?mode=… shows it. POST /taskboard-edit/{name}/cards adds a card, POST
 * /taskboard-edit/{name}/columns adds a column, and POST /taskboard-edit/{name}/cards/{id}/move
 * moves one. Each board is saved in a file of its own, so tests running side by side do not
 * meet; GET /taskboard-edit/{name}/reset starts it again.
 */

declare(strict_types=1);

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\TaskBoard;
use Caelrik\Ui\Data\InvalidBoardChange;
use Caelrik\Ui\Data\InvalidCardMove;

/** @var string $boardName */
/** @var string $boardAction */
/** @var string|null $cardId */

$boardFile = sys_get_temp_dir() . '/caelrik-browser-tests/taskboard-' . $boardName . '.json';
$initial = [
    'columns' => [
        'todo' => ['label' => 'To do', 'limit' => null],
        'doing' => ['label' => 'In progress', 'limit' => 1],
    ],
    'cards' => [
        ['id' => 1, 'status' => 'todo', 'title' => 'Write docs', 'summary' => null],
        ['id' => 2, 'status' => 'doing', 'title' => 'Fix login', 'summary' => null],
    ],
    'next' => 3,
];
if ($boardAction === '/reset' || !is_file($boardFile)) {
    @mkdir(dirname($boardFile), 0777, true);
    file_put_contents($boardFile, json_encode($initial));
    if ($boardAction === '/reset') {
        http_response_code(204);
        exit;
    }
}
/** @var array{columns: array<string, array{label: string, limit: ?int}>, cards: list<array<string, mixed>>, next: int} $data */
$data = json_decode((string) file_get_contents($boardFile), true);
$base = '/taskboard-edit/' . $boardName;
$board = static fn (): TaskBoard => TaskBoard::make('plan')->label('Plan')
    ->columns($data['columns'])
    ->cards($data['cards'])
    ->description('summary')
    ->moveUrl($base . '/cards/{id}/move')
    ->createUrl($base . '/cards')
    ->columnUrl($base . '/columns')
    ->csrf('t0k3n');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['_token'] ?? '') !== 't0k3n') {
        http_response_code(419);
        exit;
    }
    try {
        if ($boardAction === '/cards') {
            $new = $board()->newCard($_POST);
            if ($new->title === 'Nope') {
                throw new InvalidBoardChange('There is already a card named Nope.');
            }
            $data['cards'][] = ['id' => $data['next']++, 'status' => $new->column, 'title' => $new->title,
                'summary' => $new->description];
        } elseif ($boardAction === '/columns') {
            $new = $board()->newColumn($_POST);
            $data['columns'][$new->key] = ['label' => $new->label, 'limit' => $new->limit];
        } else {
            // A move: last in its column, which is enough for these tests.
            $move = $board()->cardMove($_POST);
            foreach ($data['cards'] as $index => $card) {
                if ((string) $card['id'] === $cardId) {
                    unset($data['cards'][$index]);
                    $data['cards'][] = ['status' => $move->column] + $card;
                }
            }
            $data['cards'] = array_values($data['cards']);
            file_put_contents($boardFile, json_encode($data));
            header('Content-Type: application/json');
            echo json_encode(['message' => 'Moved.']);
            exit;
        }
    } catch (InvalidBoardChange | InvalidCardMove $error) {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode($error->toArray());
        exit;
    }
    file_put_contents($boardFile, json_encode($data));
    header('Location: ' . $base, true, 303);
    exit;
}

$mode = ($_GET['mode'] ?? '') === 'dark' ? 'dark' : 'light';
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= $mode ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>Task board, editable (<?= $mode ?>)</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <?= Assets::tags('/assets') ?>
</head>
<body>
<main class="container py-3">
    <h1>Task board, editable</h1>
    <?= $board() ?>
</main>
</body>
</html>
