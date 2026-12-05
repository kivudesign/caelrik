<?php

/**
 * Operations that go on on the server, for the progress page (pages/progress.php), included by
 * index.php after session_start(). A real application gives the work to a queue; here each
 * operation's progress follows the time since it started, kept in the session.
 *
 *   POST /jobs/{job}     starts it (CSRF checked): 202 {"message", "progress": {"id", "url"}},
 *                        which makes the page's Progress follow it (action.js)
 *   GET  /jobs/{job}     its progress: {"value", "max", "status", "state"}, asked every second
 *                        by the Progress (Progress::url())
 *
 * The export ends with its report; the import stops at a row it cannot read.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Action;
use Caelrik\Ui\Components\Progress;

/** @var string $path */

const EXAMPLE_JOBS = [
    'export' => [
        'max' => 12,
        'seconds' => 8,
        'failsAt' => null,
        'running' => 'Writing page {next} of {max}',
        'done' => 'The report is ready: members.pdf, 12 pages.',
    ],
    'import' => [
        'max' => 500,
        'seconds' => 6,
        'failsAt' => 312,
        'running' => '{value} of {max} rows read',
        'failed' => 'Row 312: "ada@example" is not an e-mail address. 311 contacts were imported.',
    ],
];

// Where an operation is: its value, its status and its state, from the time since it started.
$jobProgress = static function (string $job): ?array {
    $started = $_SESSION['jobs'][$job] ?? null;
    if ($started === null) {
        return null;
    }
    $spec = EXAMPLE_JOBS[$job];
    $value = (int) min($spec['max'], floor((microtime(true) - $started) / $spec['seconds'] * $spec['max']));
    if ($spec['failsAt'] !== null && $value >= $spec['failsAt']) {
        return ['value' => $spec['failsAt'], 'max' => $spec['max'], 'status' => $spec['failed'], 'state' => 'failed'];
    }
    if ($value >= $spec['max']) {
        return ['value' => $value, 'max' => $spec['max'], 'status' => $spec['done'], 'state' => 'done'];
    }

    return [
        'value' => $value,
        'max' => $spec['max'],
        'status' => strtr($spec['running'], [
            '{value}' => (string) $value,
            '{next}' => (string) ($value + 1),
            '{max}' => (string) $spec['max'],
        ]),
        'state' => 'running',
    ];
};

if (preg_match('~^/jobs/(export|import)$~', $path, $jobRoute) === 1) {
    $job = $jobRoute[1];
    header('Cache-Control: no-store');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!hash_equals($_SESSION['csrf'], (string) ($_POST['_token'] ?? ''))) {
            http_response_code(419);
            exit('Invalid CSRF token.');
        }
        $_SESSION['jobs'][$job] = microtime(true);
        // Sent without JavaScript: the page, which follows the operation from where it is.
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
            header('Location: /progress', true, 303);
            exit;
        }
        http_response_code(202);
        header('Content-Type: application/json');
        echo json_encode([
            'message' => $job === 'export' ? 'The export started.' : 'The import started.',
            'progress' => ['id' => $job . '-progress', 'url' => '/jobs/' . $job],
        ]);
        exit;
    }
    $progress = $jobProgress($job);
    header('Content-Type: application/json');
    if ($progress === null) {
        http_response_code(404);
        echo json_encode(['message' => 'This operation has not started.']);
        exit;
    }
    echo json_encode($progress);
    exit;
}

// Each operation's button and progress. A page opened while it runs follows it from there.
$jobControls = static function (string $job, string $label, Progress $progress) use ($jobProgress): array {
    $now = $jobProgress($job);
    $progress->max(EXAMPLE_JOBS[$job]['max'])->value($now['value'] ?? 0)->status($now['status'] ?? 'Not started.');
    if (($now['state'] ?? null) === 'running') {
        $progress->url('/jobs/' . $job);
    } elseif ($now !== null) {
        $progress->addClass($now['state'] === 'done' ? 'is-done' : 'is-failed');
    }

    return [
        Action::request($job, $label, '/jobs/' . $job)->variant('primary')->solid()->csrf($_SESSION['csrf']),
        $progress,
    ];
};
