<?php

/**
 * The editable OrgChart, included by index.php after session_start(). The people are kept in the
 * session as rows, as a database table would hold them: id, name, title and parent_id. The page
 * shows the first two levels; deeper teams are loaded when they are opened. Endpoints:
 *
 *   GET  /people/{id}/team    the people who report to {id}, as the same chart (team())
 *   POST /people              a new person (OrgChart::newPerson())
 *   POST /people/{id}         _method PATCH: a changed or moved person (OrgChart::personChange())
 *                             _method DELETE: the person is removed; their team goes to their manager
 *   POST /people/reset        the sample company again
 *
 * Each change checks the CSRF token, saves, then redirects back to /org-chart (303): the page draws
 * the chart again, and its script puts it in place. A refused change answers the script with a
 * 422 and its message, and a page sent without JavaScript with a flash message.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\OrgChart;
use Caelrik\Ui\Data\InvalidPersonChange;

/** @var string $path */

const PEOPLE_SAMPLE = [
    1 => ['name' => 'Grace Hopper', 'title' => 'Chief executive', 'parent_id' => null],
    2 => ['name' => 'Ada Lovelace', 'title' => 'Chief technology officer', 'parent_id' => 1],
    3 => ['name' => 'Katherine Johnson', 'title' => 'Chief financial officer', 'parent_id' => 1],
    4 => ['name' => 'Margaret Hamilton', 'title' => 'Head of operations', 'parent_id' => 1],
    5 => ['name' => 'Alan Turing', 'title' => 'Lead engineer', 'parent_id' => 2],
    6 => ['name' => 'Barbara Liskov', 'title' => 'Engineer', 'parent_id' => 5],
    7 => ['name' => 'Annie Easley', 'title' => 'Engineer', 'parent_id' => 5],
    8 => ['name' => 'Dorothy Vaughan', 'title' => 'Accountant', 'parent_id' => 3],
    9 => ['name' => 'Mary Jackson', 'title' => 'Office manager', 'parent_id' => 4],
];

if (!isset($_SESSION['people'])) {
    $_SESSION['people'] = PEOPLE_SAMPLE;
    $_SESSION['people_next_id'] = 10;
}

// The rows of some people, as a query would return them, with team_size: how many people are
// under each one (a recursive query, or a column kept up to date, in a database).
$peopleRows = static function (callable $where): array {
    $under = static function (int $id) use (&$under): int {
        $count = 0;
        foreach ($_SESSION['people'] as $other => $person) {
            if ($person['parent_id'] === $id) {
                $count += 1 + $under($other);
            }
        }

        return $count;
    };
    $rows = [];
    foreach ($_SESSION['people'] as $id => $person) {
        if ($where($id, $person)) {
            $rows[] = ['id' => $id] + $person + ['team_size' => $under($id)];
        }
    }

    return $rows;
};

// The chart, its endpoints and its tools: the same for the page and for a team.
$peopleChart = static fn (): OrgChart => OrgChart::make('company')
    ->label('Company')
    ->search()->controls()->selectable()
    ->teamUrl('/people/{id}/team')
    ->createUrl('/people')
    ->updateUrl('/people/{id}')
    ->deleteUrl('/people/{id}')
    ->csrf($_SESSION['csrf']);

// The page: the people at the top and the people who report to them. Their own teams are
// loaded when opened (team_size counts a team that is not in the page).
$company = $peopleChart()->fromRows(
    $peopleRows(static fn (int $id, array $person): bool => $person['parent_id'] === null
        || $_SESSION['people'][$person['parent_id']]['parent_id'] === null),
    teamSize: 'team_size',
);

if (preg_match('~^/people/(\d+)/team$~', $path, $team) === 1) {
    $managerId = (int) $team[1];
    if (!isset($_SESSION['people'][$managerId])) {
        http_response_code(404);
        exit('Unknown person.');
    }
    header('Content-Type: text/html; charset=utf-8');
    echo $peopleChart()
        ->label($_SESSION['people'][$managerId]['name'] . "'s team")
        ->team((string) $managerId, $_SESSION['people'][$managerId]['name'])
        ->fromRows(
            $peopleRows(static fn (int $id, array $person): bool => $person['parent_id'] === $managerId),
            teamSize: 'team_size',
        );
    exit;
}

if (preg_match('~^/people(?:/(\d+|reset))?$~', $path, $route) === 1) {
    $token = (string) ($_POST['_token'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
    $target = $route[1] ?? null;
    // A change is checked against everyone, not only the people of the page.
    $everyone = $peopleChart()->fromRows($peopleRows(static fn (): bool => true));

    try {
        if ($target === 'reset') {
            $_SESSION['people'] = PEOPLE_SAMPLE;
            $_SESSION['people_next_id'] = 10;
        } elseif ($target === null) {
            $new = $everyone->newPerson($_POST);
            $_SESSION['people'][$_SESSION['people_next_id']++] = [
                'name' => $new->name,
                'title' => $new->title,
                'parent_id' => $new->parent === null ? null : (int) $new->parent,
            ];
        } elseif (!isset($_SESSION['people'][(int) $target])) {
            http_response_code(404);
            exit('Unknown person.');
        } elseif (($_POST['_method'] ?? '') === 'DELETE') {
            // The person, and their team goes to their manager.
            $id = (int) $target;
            $manager = $_SESSION['people'][$id]['parent_id'];
            unset($_SESSION['people'][$id]);
            foreach ($_SESSION['people'] as &$person) {
                if ($person['parent_id'] === $id) {
                    $person['parent_id'] = $manager;
                }
            }
            unset($person);
        } else {
            // A new manager moves the person, with everyone under them.
            $change = $everyone->personChange($_POST, $target);
            $_SESSION['people'][(int) $target] = [
                'name' => $change->name,
                'title' => $change->title,
                'parent_id' => $change->parent === null ? null : (int) $change->parent,
            ];
        }
    } catch (InvalidPersonChange $error) {
        // The chart's script sends X-Requested-With: its form stays open and says why.
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
            http_response_code(422);
            header('Content-Type: application/json');
            echo json_encode($error->toArray());
            exit;
        }
        $_SESSION['flash']['danger'][] = $error->getMessage();
    }

    header('Location: /org-chart', true, 303);
    exit;
}
