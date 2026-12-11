# A file upload with a preview

A profile form with a picture: once chosen, the picture shows as a preview, with its upload's progress, and is uploaded while the user fills in the rest. **Save** sends the form; the server keeps the picture, and the page shows it.

You will use: [Form](../../components/form), a [file field](../../components/upload) with [`upload()`](../../components/upload#asynchronous-uploads-filepond) (FilePond), `UploadRules` and `UploadHandler`.

## How it works

1. The user chooses a picture. The field checks its type and size, shows a preview, and posts it to your **upload endpoint**, which checks it again by its content, keeps it in a temporary folder, and answers an **id**.
2. The user sends the form. The form sends that id in place of the file, and the page **claims** it: the picture moves to its final folder, with a random name.
3. A **route of yours** serves the picture, to whoever may see it.

The files stay outside the web root: nothing uploaded can be opened, or run, by its URL.

## 1. The upload endpoint

```php
use Caelrik\Ui\Upload\UploadException;
use Caelrik\Ui\Upload\UploadedFile;
use Caelrik\Ui\Upload\UploadHandler;
use Caelrik\Ui\Upload\UploadRules;

// Outside the web root: uploads wait in tmp/ until the form claims them, then go to photos/.
$storage = '/var/app-data';
$rules = UploadRules::images()->maxSize('2M');
$handler = new UploadHandler($rules, $storage . '/tmp');

// POST /upload/photo: FilePond sends the picture as soon as it is chosen.
// DELETE /upload/photo: the user removed it before sending the form; the body is its id.
if ($path === '/upload/photo') {
    header('Content-Type: text/plain');
    if (!hash_equals($csrfToken, (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $handler->revert(trim((string) file_get_contents('php://input')));
        exit;
    }
    try {
        // One file: answer its id, which the form sends in place of the file.
        $files = UploadedFile::fromGlobals(current($_FILES) ?: []);
        if (count($files) !== 1) {
            throw new UploadException('Send one picture.');
        }
        echo $handler->process($files[0]);
    } catch (UploadException $error) {
        http_response_code(422);
        echo $error->getMessage();   // shown under the picture
    }
    exit;
}
```

- **`UploadRules::images()`**: JPEG, PNG, GIF and WebP. **`maxSize('2M')`** is checked in the browser, and again by `process()`.
- **`process()`** reads the file's real type from its content, checks that its extension matches it (`photo.php.jpg` is refused), and keeps it under a random id.
- **The CSRF token** comes in the `X-CSRF-TOKEN` header: the field sends the form's own token (step 2).

## 2. The form

```php
use Caelrik\Ui\Components\Form;
use Caelrik\Ui\Components\Form\Field;

$errors = [];
$photo = null;
// POST /profile: the form, with the picture's id.
if ($path === '/profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string) ($_POST['_token'] ?? ''))) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
    try {
        $id = (string) ($_POST['photo'] ?? '');
        $photo = $id === '' ? null : $handler->claim($id, $storage . '/photos');
        $errors['photo'] = $photo === null ? 'Choose a picture.' : null;
    } catch (UploadException $error) {
        $errors['photo'] = $error->getMessage();
    }
    $errors = array_filter($errors);
    // Save $photo->name with the user's profile.
}

$form = Form::make('profile')
    ->action('/profile')
    ->csrf($csrfToken)
    ->add(Field::file('photo', 'Profile picture')->rules($rules)->upload('/upload/photo')->required())
    ->errors($errors)
    ->submit('Save');
```

- **`rules($rules)`**: the same rules as the endpoint. They set the input's `accept`, and its help text ("JPG, JPEG, PNG, GIF, WEBP. Up to 2 MB.").
- **`upload()`** makes the field a FilePond field: the preview, the progress, and the upload as soon as the picture is chosen.
- **`claim()`** checks the file again, and moves it to `photos/` under a random name (`$photo->name`, such as `9476d3a1….png`). An id can be claimed once only.
- **`$photo`** is a `StoredFile`: its `path`, its random `name`, its `originalName` (for display only, never in a path), its `mimeType` and its `size`.

## 3. Showing the picture

```php
// GET /photos/{name}: the stored picture. Check that the user may see it first.
if (preg_match('~^/photos/([a-f0-9]{32}\.(?:jpg|png|gif|webp))$~', $path, $match) === 1) {
    $file = $storage . '/photos/' . $match[1];
    if (!is_file($file)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($file));
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}
```

```php
<img src="/photos/<?= htmlspecialchars($photo->name) ?>" alt="Your profile picture" width="160">
```

The pattern accepts only the names `claim()` makes, so a request cannot reach another folder.

## Good to know

- **Pictures never claimed** (a form left before **Save**) stay in `tmp/`: run `$handler->purge(86400)` from a cron job to delete those older than a day.
- **Without JavaScript**, the field is a plain file input, and the form sends the file itself: store it with `$handler->store(UploadedFile::fromGlobals($_FILES['photo'])[0], $storage . '/photos')`. The example's [`article.php`](https://github.com/kivudesign/caelrik/blob/main/examples/plain/article.php) handles both.
- **Several files**: `UploadRules::documents()->maxFiles(3)` and `Field::file('attachments')`; the form sends one id per file, each claimed in turn (see [File upload](../../components/upload#asynchronous-uploads-filepond)).
- **To crop the picture first**, use `imageEditor()` instead of `upload()`: the user crops, rotates or flips it, and the form sends the edited picture (see [Editing a picture](../../components/upload#editing-a-picture)).
- **In Laravel and Symfony**, the steps are the same: `new UploadedFile($file->getPathname(), $file->getClientOriginalName(), $file->getError())` takes the framework's file, and the framework checks the CSRF header (Laravel) or you do (Symfony, `isCsrfTokenValid()`).
