# File manager

A file manager on [elFinder 2.1](https://studio-42.github.io/elFinder/), locked down: one local folder outside the web root, mandatory authorization, content-checked uploads and CSRF protection. It has Bootstrap's look, in light and dark mode.

<Demo name="file-manager" :min-height="480" />

<<< @/demos/file-manager.php

The demo answers elFinder in your browser, from a sample folder: browse it, search it, open the tree, preview `notes.txt` or `logo.svg` (select it and press Space), switch to the list view. Creating, renaming, deleting and uploading are refused with a message, as the demo has no server. A real File Manager talks to a PHP connector: see [Setup](#setup), and `examples/plain/files.php` in the repository.

## Setup

The File Manager is the only component that needs jQuery (3.7 or 4): elFinder runs on it. Load it on the page before the Caelrik tags:

```html
<script src="https://cdn.jsdelivr.net/npm/jquery@4.0.0/dist/jquery.min.js" defer></script>
```

Without it, the File Manager does not start, and the console says so.

```bash
composer require studio-42/elfinder
php artisan vendor:publish --tag=caelrik-elfinder   # Laravel: elFinder's assets in public/vendor/elfinder
```

In Symfony or plain PHP, serve `vendor/studio-42/elfinder/{css,img,js,sounds}` under a URL, for example `/elfinder/`.

```php
use Caelrik\Ui\Components\FileManager;
use Caelrik\Ui\FileManager\{FileManagerConfig, FileManagerConnector};
use Caelrik\Ui\Upload\UploadRules;

// The page
$fileManager = FileManager::make('files')
    ->title('Shared files')
    ->url('/files/connector')
    ->assetsUrl('/elfinder')
    ->csrf($csrfToken);

// GET|POST /files/connector
FileManagerConnector::run(
    FileManagerConfig::local('/var/app/files', UploadRules::images()->withType('application/pdf', ['pdf']))
        ->alias('Shared files'),
    authorized: $user->can('manage-files'),
);
```

## Methods

### FileManager (the page)

| Method | Default | Use |
|---|---|---|
| `FileManager::make($id)` | an id of its own | The element's `id`. |
| `url($url)` | **required** | The connector: your endpoint that calls `FileManagerConnector::run()`. It accepts `GET` and `POST`. |
| `assetsUrl($url)` | `'/elfinder'` | Where elFinder's `css/`, `img/`, `js/` and `sounds/` folders are served. |
| `title($title)` | `'File manager'` | The region's accessible name. |
| `height($height)` | `500` | The height in pixels: 200 or more. |
| `lang($lang)` | `'en'` | The interface's language: `'fr'`, `'pt_BR'`, loaded from `assetsUrl()/js/i18n/`. |
| `csrf($token, $header = 'X-CSRF-TOKEN')` | none | Your framework's token, in a header with every request; elFinder adds its own on top. |
| `options($options)` | | elFinder's own client options. |

### FileManagerConfig and the connector (the endpoint)

| Method | Default | Use |
|---|---|---|
| `FileManagerConfig::local($root, $rules = null)` | | The folder users see: an existing directory, best outside the web root. `$rules` are the accepted uploads (an `UploadRules`); by default images, PDF and plain text up to 5 MB. |
| `alias($alias)` | the folder's name | The root folder's name, shown to users. |
| `readOnly($readOnly = true)` | off | Browse and download only: every command that changes files is refused. |
| `allow(...$commands)` | none | Optional commands: `mkfile`, `put` (edit text files), `zipdl` (download as zip), `resize`. `archive`, `extract`, `netmount` and `chmod` can never be enabled. |
| `FileManagerConnector::run($config, $authorized)` | | Answers the request and ends it: call it last. `$authorized` is your own check (a policy, a voter, a role): there is no default, and `false` answers 403. |

`FileManagerConnector::run()` has no default for `authorized`: decide who may use it.

## Look

The File Manager follows Bootstrap and the color mode: its toolbar, folder tree, files, menus and dialogs take Bootstrap's colors, radius and font, read from its CSS variables (`--bs-body-bg`, `--bs-primary`, `--caelrik-radius`…), so a [custom theme](../guides/theming) restyles it too. Its icons are [Bootstrap Icons](https://icons.getbootstrap.com) and take the text color.

- elFinder still uses jQuery UI for dragging, selecting, resizing and its dialogs; only jQuery UI's layout rules are loaded, not its theme. Both are in the File Manager's chunk, loaded only on pages with a File Manager.
- elFinder's own stylesheet is loaded from `assetsUrl()`, and its `theme.css` is not: the Bootstrap look replaces it. To use another elFinder theme, load its stylesheet after the page's and give it Caelrik's specificity (`.caelrik-filemanager.elfinder …`).
- The file type icons in the folder view, and Quick Look's dark window, are elFinder's.

## Security

- One local folder: keep it outside the web root, and use one root per tenant or user when files are private.
- Uploads are checked by content with the same rules as `UploadHandler`; renaming a file to a dangerous extension is refused.
- Dotfiles (`.htaccess`, `.env`) are hidden and can be neither read nor written.
- Under a CSP, elFinder also needs `style-src-attr 'unsafe-inline'` (see [CSP](../guide/csp)).

## Accessibility

The region is named, the selected folder has enough contrast, the folder-tree arrows have 24 px hit areas, and elFinder's keyboard shortcuts work. elFinder does not expose its file list and folder tree as ARIA widgets, so screen readers announce little structure: if screen-reader users must manage files, also give them a plain list and upload form.
