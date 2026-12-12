<?php

/**
 * While the example runs with php -S, an error or an exception shows on Hitilafu's page
 * (wepesi/hitilafu, a dev dependency): its message, the code around it, the stack trace and
 * the request. A request from fetch() gets the same as JSON. Included by index.php.
 *
 * The solutions below say what to do for the exceptions Caelrik UI throws most often, when a
 * component is given a value it does not take.
 */

declare(strict_types=1);

use Wepesi\Hitilafu\Hitilafu;

$docs = 'https://kivudesign.github.io/caelrik';

Hitilafu::register()
    ->setAppName('Caelrik UI example')
    ->setTheme('light')
    ->setBasePath(dirname(__DIR__, 2))
    // 'Unknown badge color "pink": use …', 'Unsupported chart type "pie3d". Supported: …'.
    ->addSolution(
        '#^(Unknown|Unsupported) [A-Za-z ]+ "#',
        'A value the component does not take',
        'The message names the value and the values it takes ("use …" or "Supported: …"): '
        . 'check the spelling and the case. '
        . 'The method that threw is in the stack trace; the component\'s page lists its methods and their values.',
        [['text' => 'Components', 'url' => $docs . '/components/']],
    )
    // Component ids and the field names of rows.
    ->addSolution(
        '#^Invalid (component id|field name|field|header name) "#',
        'An id or a name Caelrik cannot use',
        'A component id starts with a letter, then letters, digits, - and _ ("sales-chart"). '
        . 'A field name is letters, digits and _, with at most one dot for a related value ("customer.name").',
        [['text' => 'Data and endpoints', 'url' => $docs . '/guide/data']],
    )
    // Dates read from a request or a database row.
    ->addSolution(
        '#^Invalid date "#',
        'A date that is not ISO 8601',
        'Dates are read as 2026-11-05, 2026-11-05T14:30 or 2026-11-05 14:30:00, with seconds and an offset if needed. '
        . 'Format a DateTime with format(\'Y-m-d\') or DATE_ATOM, or give the DateTimeInterface itself.',
    )
    // An endpoint given a method its requests cannot use.
    ->addSolution(
        '#are sent with (POST|GET)#',
        'An HTTP method the browser does not send',
        'The message lists the methods the component sends its requests with: give one of them, '
        . 'and answer that method in your route.',
        [['text' => 'Data and endpoints', 'url' => $docs . '/guide/data']],
    );
