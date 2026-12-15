<?php

/**
 * The contact form, included by index.php after session_start().
 *
 *   POST /contact   checks the CSRF token with hash_equals() and the values with the form's own
 *                   rules (validate()): errors are shown under the fields, and a sent message
 *                   becomes a notification.
 */

declare(strict_types=1);

use Caelrik\Ui\Components\Form;
use Caelrik\Ui\Components\Form\Field;

/** @var string $path */

$form = Form::make('contact')
    ->action('/contact')
    ->csrf($_SESSION['csrf'])
    ->add(
        Field::text('name')->required()->maxLength(80),
        Field::email('email')->required(),
        Field::tel('phone')->mask('(999) 999-9999')->help('Optional.'),
        Field::textarea('message')->required()->minLength(10),
    )
    ->submit('Send');

$message = null;

if ($path === '/contact' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['_token'] ?? ''))) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
    // The same rules as the browser's, from the fields: the server's check is the one that counts.
    $errors = $form->validate($_POST);
    if ($errors === []) {
        $message = 'Thanks, your message was sent.';
    } else {
        $form->errors($errors)->values($_POST);
    }
}
