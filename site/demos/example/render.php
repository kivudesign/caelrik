<?php

/**
 * Answers one GET of the plain PHP example, as `php -S localhost:8000 examples/plain/index.php`
 * would: the static example app (build.php) runs it in a process of its own for each page and
 * each answer it keeps, since the example ends its answers with exit.
 *
 *     php site/demos/example/render.php /task-board
 *
 * The page is written on the standard output; PHP's warnings and errors on the standard error,
 * which fails the build.
 */

declare(strict_types=1);

$uri = $argv[1] ?? '/';
$_SERVER['REQUEST_URI'] = $uri;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
// The pages that answer only on the computer they run on (the theme builder, the file manager).
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
parse_str((string) parse_url($uri, PHP_URL_QUERY), $_GET);
$_REQUEST = $_GET;

require dirname(__DIR__, 3) . '/examples/plain/index.php';
