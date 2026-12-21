<?php

/**
 * The Members page: an admin page that lists, adds, changes and deletes records, included by
 * index.php after session_start(). The members are kept in the session, as a database table
 * would hold them (id, name, email, role). The recipe "An admin page for records" of the
 * documentation is this code. Endpoints:
 *
 *   GET  /members/data     the grid's rows: Grid::respond() pages, sorts, searches and filters
 *   POST /members          a new member (the New member form)
 *   PATCH /members/{id}    a member changed (the Edit form; POST with _method PATCH)
 *   DELETE /members/{id}   a member deleted
 *   POST /members/reset    the sample members again
 *
 * Each change checks the CSRF token, then the fields, and answers JSON: {"message"} (shown in a
 * toast), or a 422 with {"errors": {"field": ["..."]}}, shown on the fields of the form.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Form;
use Caelrik\Ui\Components\Form\Field;
use Caelrik\Ui\Components\Grid;
use Caelrik\Ui\Components\Grid\Column;
use Caelrik\Ui\Components\Grid\Filter;
use Caelrik\Ui\Data\ArrayDataSource;

/** @var string $path */

const MEMBER_ROLES = ['admin' => 'Administrator', 'editor' => 'Editor', 'viewer' => 'Viewer'];

const MEMBERS_SAMPLE = [
    ['id' => 1, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'admin'],
    ['id' => 2, 'name' => 'Alan Turing', 'email' => 'alan@example.com', 'role' => 'editor'],
    ['id' => 3, 'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'role' => 'editor'],
    ['id' => 4, 'name' => 'Katherine Johnson', 'email' => 'katherine@example.com', 'role' => 'viewer'],
    ['id' => 5, 'name' => 'Margaret Hamilton', 'email' => 'margaret@example.com', 'role' => 'viewer'],
];

$_SESSION['members'] ??= ['rows' => MEMBERS_SAMPLE, 'next' => 6];

// The form of a member, for New member and for Edit: the same fields, checked in the browser
// first (required(), email()), then by the endpoint.
$memberForm = static fn (string $id): Form => Form::make($id)->add(
    Field::text('name', 'Name')->required()->maxLength(80),
    Field::email('email', 'E-mail')->required(),
    Field::select('role', MEMBER_ROLES, 'Role')->required(),
);

// The grid: its rows come from /members/data, sorted by name until the user sorts. Edit opens
// the member's form, filled with the row's values; Delete asks first. After each, the grid
// loads its page of rows again.
$members = Grid::make('members')
    ->caption('Members')
    ->url('/members/data')
    ->pageSize(10)
    ->column('id', 'ID', static fn (Column $c) => $c->hidden())
    ->column('name', 'Name')
    ->column('email', 'E-mail')
    ->column('role', 'Role', static fn (Column $c) => $c
        ->format(static fn (string $role): string => MEMBER_ROLES[$role] ?? $role)
        ->filter(Filter::select(MEMBER_ROLES)))
    ->defaultSort('name')
    ->actions(
        Action::request('edit', 'Edit', '/members/{id}')
            ->method('PATCH')
            ->icon('pencil')
            ->csrf($_SESSION['csrf'])
            ->form($memberForm('member-edit'), 'Edit {name}', 'Save'),
        Action::request('delete', 'Delete', '/members/{id}')
            ->method('DELETE')
            ->variant('danger')
            ->icon('trash')
            ->confirm('Delete {name}?', 'This cannot be undone.')
            ->csrf($_SESSION['csrf']),
    );

// New member, above the grid: refreshes() reloads the grid once the member is added.
$newMember = Action::request('new-member', 'New member', '/members')
    ->variant('primary')
    ->solid()
    ->icon('plus-lg')
    ->csrf($_SESSION['csrf'])
    ->form($memberForm('member-new'), 'New member', 'Add')
    ->refreshes('members');

if ($path === '/members/data') {
    header('Content-Type: application/json');
    echo json_encode($members->respond(new ArrayDataSource($_SESSION['members']['rows']), $_GET));
    exit;
}

// A request action sends its method (DELETE); a form in a modal posts it in _method (PATCH), as
// a form sent without JavaScript does.
$method = strtoupper((string) ($_POST['_method'] ?? $_SERVER['REQUEST_METHOD'] ?? 'GET'));
$changed = in_array($method, ['POST', 'PATCH', 'DELETE'], true);
if ($changed && preg_match('~^/members(?:/(\d+|reset))?$~', $path, $route) === 1) {
    // The token comes in the X-CSRF-TOKEN header from the page's script, in _token without it.
    $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_token'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
    $answer = static function (int $status, array $body): never {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($body);
        exit;
    };

    if (($route[1] ?? '') === 'reset') {
        $_SESSION['members'] = ['rows' => MEMBERS_SAMPLE, 'next' => 6];
        header('Location: /members', true, 303);
        exit;
    }

    $rows = $_SESSION['members']['rows'];
    $id = isset($route[1]) ? (int) $route[1] : null;
    $index = $id === null ? null : array_search($id, array_column($rows, 'id'), true);
    if ($id !== null && $index === false) {
        $answer(404, ['message' => 'This member no longer exists.']);
    }

    if ($id !== null && $method === 'DELETE') {
        array_splice($rows, $index, 1);
        $_SESSION['members']['rows'] = $rows;
        $answer(200, ['message' => $rows === [] ? 'The last member was deleted.' : 'The member was deleted.']);
    }

    // New member (POST /members) or Edit (PATCH /members/{id}): check every field, as the
    // browser did, since a request can come from anywhere.
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $role = (string) ($_POST['role'] ?? '');
    $errors = [];
    if ($name === '' || mb_strlen($name) > 80) {
        $errors['name'][] = 'Enter a name of 80 characters at most.';
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'][] = 'Enter a valid e-mail address.';
    } else {
        foreach ($rows as $other) {
            if ($other['id'] !== $id && strcasecmp($other['email'], $email) === 0) {
                $errors['email'][] = "{$other['name']} already has this address.";
            }
        }
    }
    if (!isset(MEMBER_ROLES[$role])) {
        $errors['role'][] = 'Choose a role.';
    }
    if ($errors !== []) {
        $answer(422, ['message' => 'Check the fields.', 'errors' => $errors]);
    }

    $member = ['name' => $name, 'email' => $email, 'role' => $role];
    if ($id === null && $method === 'POST') {
        $rows[] = ['id' => $_SESSION['members']['next']++] + $member;
        $_SESSION['members']['rows'] = $rows;
        $answer(201, ['message' => "$name was added."]);
    }
    if ($id !== null && $method === 'PATCH') {
        $rows[$index] = ['id' => $id] + $member;
        $_SESSION['members']['rows'] = $rows;
        $answer(200, ['message' => "$name was saved."]);
    }
    $answer(405, ['message' => 'This request is not allowed here.']);
}
