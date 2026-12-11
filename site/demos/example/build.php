<?php

/**
 * The example app of the documentation site, included by site/demos/build.php: the plain PHP
 * example (examples/plain), each of its pages as a static page, as its index.php answers it
 * (render.php). A demo opened from the documentation shows how the components fit in an
 * application, and the example's pages are online as soon as they are merged.
 *
 *   site/public/example/<page>.html          a page of the example (index.html: its dashboard)
 *   site/public/example/answers.json         what its pages ask its server for when they open:
 *                                            the grid's rows, the calendar's events, the org
 *                                            chart's teams and the gauges' values
 *   site/.generated/example-pages.json       {demo: page}: the page of each demo, which its
 *                                            "Open it in the example app" link opens (Demo.vue)
 *
 * The pages' URLs are rewritten: a page to <page>.html, the pictures and the bundle to the
 * site's copies, and the endpoints to demo-api/example/, which demo-runtime.js answers: from
 * answers.json, or, for a change, with a message that nothing is saved, since there is no
 * server. Each page says so, and how to run the example.
 *
 * @var string $root   the repository
 * @var string $public site/public
 */

declare(strict_types=1);

use Caelrik\Ui\Support\Html;

/** @var array<string, array{title: string, icon: string, group: ?string, page?: string, demos?: list<string>, docs?: string}> $examplePages */
$examplePages = require $root . '/examples/plain/pages.php';
$repository = 'https://github.com/kivudesign/caelrik';

// Each answer in a process of its own, with sessions of its own: the sample data.
$sessions = sys_get_temp_dir() . '/caelrik-static-example-' . getmypid();
if (!is_dir($sessions)) {
    mkdir($sessions, 0700, true);
}
// $optional: null when the example cannot answer, instead of failing the build.
$render = static function (string $uri, bool $optional = false) use ($root, $sessions): ?string {
    $process = proc_open([
        PHP_BINARY,
        '-d', 'display_errors=stderr',
        '-d', 'html_errors=0',
        '-d', 'error_reporting=-1',
        '-d', 'session.save_path=' . $sessions,
        __DIR__ . '/render.php',
        $uri,
    ], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) {
        fwrite(STDERR, "The example could not be run for $uri.\n");
        exit(1);
    }
    $output = (string) stream_get_contents($pipes[1]);
    $errors = trim((string) stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $errors !== '') {
        if ($optional) {
            return null;
        }
        fwrite(STDERR, "The example failed on $uri:\n$errors\n");
        exit(1);
    }

    return $output;
};

$slug = static fn (string $route): string => $route === '/' ? 'index' : trim($route, '/');
foreach (array_keys($examplePages) as $route) {
    if (preg_match('~^/[a-z0-9-]*$~', $route) !== 1) {
        fwrite(STDERR, "The example's page $route cannot be a static page: use a-z, 0-9 and -.\n");
        exit(1);
    }
}

// An URL of the example, from the root (/task-board, /assets/caelrik.js, /people), in the
// static app, which is site/public/example/.
$url = static function (string $value) use ($examplePages, $slug): string {
    if (preg_match('~^(/(?!/)[^?#]*)(.*)$~s', $value, $match) !== 1) {
        return $value;
    }
    [, $path, $rest] = $match;

    return match (true) {
        isset($examplePages[$path]) => $slug($path) . '.html' . $rest,
        str_starts_with($path, '/assets/') => '../demo-assets/caelrik/' . substr($path, 8) . $rest,
        $path === '/example.css' => '../demo-assets/example.css' . $rest,
        $path === '/elfinder', str_starts_with($path, '/elfinder/')
            => '../demo-assets/elfinder' . substr($path, 9) . $rest,
        $path === '/logo.svg', str_starts_with($path, '/demo-api/'),
        preg_match('~^/(images/carousel|media|files)/[^/]+\.[A-Za-z0-9]+$~', $path) === 1 => '..' . $path . $rest,
        // The file manager answers from the documentation's own sample folder.
        $path === '/files/connector' => '../demo-api/elfinder' . $rest,
        default => '../demo-api/example' . $path . $rest,
    };
};

// The options of a component (data-caelrik-options): their URLs, such as moveUrl and teamUrl.
$options = static function (mixed $value) use (&$options, $url): mixed {
    if (is_string($value)) {
        return preg_match('#^/(?!/)[A-Za-z0-9._~%{}/?=&-]*$#', $value) === 1 ? $url($value) : $value;
    }
    if (is_array($value)) {
        return array_map($options, $value);
    }
    if ($value instanceof stdClass) {
        foreach (get_object_vars($value) as $key => $item) {
            $value->{$key} = $options($item);
        }
    }

    return $value;
};

// What this copy is, before each page's title. Its code takes the note's color (contrast).
$code = static fn (string $text): string => Html::tag('code', ['class' => 'text-reset'], Html::escape($text));
$notice = static fn (string $route): string => Html::tag('div', [
    'class' => 'alert alert-info small py-2 mb-3',
    'role' => 'note',
], 'A static copy of the plain PHP example: there is no server, so nothing is saved. To try the endpoints '
    . 'too, run it on your computer (' . Html::tag('a', [
        'class' => 'alert-link',
        'href' => $repository . '/tree/main/examples/plain',
    ], 'examples/plain') . '): ' . $code('php -S localhost:8000 examples/plain/index.php')
    . ', then open ' . $code('http://localhost:8000' . $route) . '.');

$static = static function (string $html, string $route) use ($url, $options, $notice): string {
    // The runtime first: it answers the endpoints and follows ?mode=dark.
    $html = (string) preg_replace(
        '~<head>~',
        "<head>\n    <script src=\"../demo-assets/demo-runtime.js\"></script>",
        $html,
        1,
    );
    $html = (string) preg_replace_callback(
        '~\s(href|src|action|formaction|poster|data-url)="(/(?!/)[^"]*)"~',
        static fn (array $match): string => ' ' . $match[1] . '="' . $url($match[2]) . '"',
        $html,
    );
    $html = (string) preg_replace_callback(
        '~\sdata-caelrik-options="([^"]*)"~',
        static function (array $match) use ($options): string {
            $decoded = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), false);
            if ($decoded === null) {
                return $match[0];
            }
            $json = json_encode(
                $options($decoded),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
            );

            return ' data-caelrik-options="' . htmlspecialchars($json, ENT_QUOTES | ENT_HTML5) . '"';
        },
        $html,
    );

    // Before the page's title: what this copy is.
    return (string) preg_replace('~(<h1 class="caelrik-admin-title)~', $notice($route) . '$1', $html, 1);
};

if (!is_dir($public . '/example')) {
    mkdir($public . '/example', 0755, true);
}
array_map('unlink', glob($public . '/example/*') ?: []);
copy($root . '/examples/plain/example.css', $public . '/demo-assets/example.css');

$rendered = [];
foreach (array_keys($examplePages) as $route) {
    $rendered[$route] = (string) $render($route);
    file_put_contents($public . '/example/' . $slug($route) . '.html', $static($rendered[$route], $route));
}

// What the pages ask the server for when they open.
$answers = [];
$json = static function (string $uri) use ($render): mixed {
    return json_decode((string) $render($uri), false, 512, JSON_THROW_ON_ERROR);
};
// The grid's rows, all of them: the runtime sorts, searches and pages them as the endpoint does.
$answers['/people.json'] = ['rows' => $json('/people.json?draw=1&start=0&length=-1')->data];
$answers['/members/data'] = ['rows' => $json('/members/data?draw=1&start=0&length=-1')->data];
// The calendar's events, six months around the day the site is built.
$answers['/events.json'] = ['type' => 'application/json', 'body' => (string) $render(sprintf(
    '/events.json?start=%s&end=%s',
    date('Y-m-d', strtotime('-180 days')),
    date('Y-m-d', strtotime('+180 days')),
))];
foreach (['cpu', 'memory', 'disk', 'latency'] as $gauge) {
    $answers['/gauges/' . $gauge . '.json'] = [
        'type' => 'application/json',
        'body' => (string) $render('/gauges/' . $gauge . '.json'),
    ];
}
// Order 1042's steps (order-steps.php), as the Timeline page's order asks for them,
// at each step: the runtime answers with the last one reached since the order was placed.
$orderSteps = require $root . '/examples/plain/order-steps.php';
$orderTimeline = Caelrik\Ui\Components\Timeline::make('order-timeline')->dateFormat('H:i:s');
$answers['/orders/1042/steps'] = [
    'at' => $orderSteps['at'],
    'steps' => array_map(static function (int $seconds) use ($orderSteps, $orderTimeline): array {
        [$events, $delivered] = ($orderSteps['events'])((float) $seconds);

        return [$seconds, $orderTimeline->answer($events, $delivered)];
    }, array_values($orderSteps['at'])),
];
// The org chart's teams, loaded when they are opened: the people with a team (the example
// answers only for them).
preg_match_all('~data-person="(\d+)"~', (string) $render('/org-chart'), $people);
foreach (array_unique($people[1]) as $id) {
    $team = $render('/people/' . $id . '/team', true);
    if ($team !== null) {
        $answers['/people/' . $id . '/team'] = ['type' => 'text/html', 'body' => $static($team, '/org-chart')];
    }
}
// The pages that links updating a part of a page (Action::ajax(), Chart::ajax()) fetch: the
// same page with their query (?period=week). The runtime answers such a request (it has an
// X-Caelrik-Target header) with that page, as the example's server does.
foreach ($rendered as $route => $html) {
    preg_match_all('~<a href="(\?[^"]*)"[^>]*\sdata-caelrik-ajax="~', $html, $links);
    foreach (array_unique($links[1]) as $query) {
        $query = html_entity_decode($query, ENT_QUOTES | ENT_HTML5);
        $answers['ajax:' . $route . $query] = [
            'type' => 'text/html',
            'body' => $static((string) $render($route . $query), $route),
        ];
    }
}
file_put_contents(
    $public . '/example/answers.json',
    json_encode($answers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
);

// The page of each demo: the page that shows it, or the page of its documentation.
$demoPages = [];
foreach ($examplePages as $route => $entry) {
    foreach ($entry['demos'] ?? [] as $demo) {
        $demoPages[$demo] ??= $slug($route);
    }
    if (isset($entry['docs'])) {
        $demoPages[explode('#', $entry['docs'])[0]] ??= $slug($route);
    }
}
// Another demo of a documentation page ("tabs-vertical" on the Tabs page): that page's.
$named = $demoPages;
foreach (glob(dirname(__DIR__) . '/*.php') ?: [] as $file) {
    $demo = basename($file, '.php');
    foreach ($named as $name => $page) {
        if (!isset($demoPages[$demo]) && str_starts_with($demo, $name . '-')) {
            $demoPages[$demo] = $page;
        }
    }
}
ksort($demoPages);
if (!is_dir($root . '/site/.generated')) {
    mkdir($root . '/site/.generated', 0755, true);
}
file_put_contents(
    $root . '/site/.generated/example-pages.json',
    json_encode($demoPages, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
);

array_map('unlink', glob($sessions . '/*') ?: []);
rmdir($sessions);

echo 'Wrote ' . count($examplePages) . " pages of the plain PHP example to site/public/example\n";
