<?php

/**
 * An editable org chart, included by server.php: GET /orgchart-edit/{name}?mode=… shows it, with
 * the first two levels in the page; GET /orgchart-edit/{name}/team/{id} answers a team loaded when
 * it is opened. POST /orgchart-edit/{name}/people adds a person; POST
 * /orgchart-edit/{name}/people/{id} changes or removes one (_method PATCH or DELETE). Each chart
 * is saved in a file of its own, so tests running side by side do not meet;
 * GET /orgchart-edit/{name}/reset starts it again.
 */

declare(strict_types=1);

use Caelrik\Ui\Assets;
use Caelrik\Ui\Components\OrgChart;
use Caelrik\Ui\Data\InvalidPersonChange;

/** @var string $chartName */
/** @var string $chartAction */
/** @var string|null $personId */
/** @var string|null $teamOf */

$chartFile = sys_get_temp_dir() . '/caelrik-browser-tests/orgchart-' . $chartName . '.json';
$initial = [
    'people' => [
        'grace' => ['name' => 'Grace Hopper', 'title' => 'Chief executive', 'parent' => null],
        'ada' => ['name' => 'Ada Lovelace', 'title' => 'CTO', 'parent' => 'grace'],
        'katherine' => ['name' => 'Katherine Johnson', 'title' => 'CFO', 'parent' => 'grace'],
        'alan' => ['name' => 'Alan Turing', 'title' => 'Lead engineer', 'parent' => 'ada'],
        'barbara' => ['name' => 'Barbara Liskov', 'title' => 'Engineer', 'parent' => 'alan'],
    ],
    'next' => 1,
];
if ($chartAction === '/reset' || !is_file($chartFile)) {
    @mkdir(dirname($chartFile), 0777, true);
    file_put_contents($chartFile, json_encode($initial));
    if ($chartAction === '/reset') {
        http_response_code(204);
        exit;
    }
}
/** @var array{people: array<string, array{name: string, title: ?string, parent: ?string}>, next: int} $data */
$data = json_decode((string) file_get_contents($chartFile), true);

// Everyone under a person, as the database would count them.
$under = static function (string $id) use (&$data, &$under): int {
    $count = 0;
    foreach ($data['people'] as $other => $person) {
        if ($person['parent'] === $id) {
            $count += 1 + $under((string) $other);
        }
    }

    return $count;
};
$level = static function (string $id) use (&$data): int {
    $level = 1;
    for ($parent = $data['people'][$id]['parent']; $parent !== null; $parent = $data['people'][$parent]['parent']) {
        $level++;
    }

    return $level;
};
$base = '/orgchart-edit/' . $chartName;
$chart = static fn (): OrgChart => OrgChart::make('people')->label('Company')
    ->search()->controls()
    ->teamUrl($base . '/team/{id}')
    ->createUrl($base . '/people')
    ->updateUrl($base . '/people/{id}')
    ->deleteUrl($base . '/people/{id}')
    ->csrf('t0k3n');
// The people of the page (two levels), or of a team; those with people under them not shown
// get the size of their team.
$fill = static function (OrgChart $chart, callable $shown) use (&$data, $under): OrgChart {
    foreach ($data['people'] as $id => $person) {
        $id = (string) $id;
        if (!$shown($id)) {
            continue;
        }
        $reportsShown = array_filter(
            array_keys($data['people']),
            static fn ($other): bool => $data['people'][$other]['parent'] === $id && $shown((string) $other),
        );
        $chart->node($id, $person['name'], $person['title'], $person['parent'], teamSize: $reportsShown === [] ? $under($id) : null);
    }

    return $chart;
};
$page = static fn (): OrgChart => $fill($chart(), static fn (string $id): bool => $level($id) <= 2);

if ($teamOf !== null) {
    if (!isset($data['people'][$teamOf])) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo $fill(
        $chart()->label($data['people'][$teamOf]['name'] . "'s team")->team($teamOf, $data['people'][$teamOf]['name']),
        static fn (string $id): bool => $data['people'][$id]['parent'] === $teamOf,
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['_token'] ?? '') !== 't0k3n') {
        http_response_code(419);
        exit;
    }
    // Every person is checked against everyone, not only the people of the page.
    $everyone = $fill($chart(), static fn (): bool => true);
    try {
        if ($personId === null) {
            $new = $everyone->newPerson($_POST);
            $data['people']['person' . $data['next']++] = ['name' => $new->name, 'title' => $new->title, 'parent' => $new->parent];
        } elseif (!isset($data['people'][$personId])) {
            http_response_code(404);
            exit;
        } elseif (($_POST['_method'] ?? '') === 'DELETE') {
            // The people who reported to them report to their manager.
            $manager = $data['people'][$personId]['parent'];
            unset($data['people'][$personId]);
            foreach ($data['people'] as &$person) {
                if ($person['parent'] === $personId) {
                    $person['parent'] = $manager;
                }
            }
            unset($person);
        } else {
            if (($_POST['title'] ?? '') === 'Locked') {
                throw new InvalidPersonChange('That person is locked.');
            }
            $change = $everyone->personChange($_POST, $personId);
            $data['people'][$personId] = ['name' => $change->name, 'title' => $change->title, 'parent' => $change->parent];
        }
    } catch (InvalidPersonChange $error) {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode($error->toArray());
        exit;
    }
    file_put_contents($chartFile, json_encode($data));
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
    <title>Editable org chart (<?= $mode ?>)</title>
    <link rel="stylesheet" href="/vendor/bootstrap/css/bootstrap.min.css">
    <?= Assets::tags('/assets') ?>
</head>
<body>
<main class="container py-3">
    <h1>Editable org chart</h1>
    <?= $page() ?>
</main>
</body>
</html>
