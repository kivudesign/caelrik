# Getting started

Caelrik UI is a set of PHP components that render accessible Bootstrap 5 markup. A small JavaScript bundle then enhances them with proven open-source libraries (DataTables, Apache ECharts, Inputmask, FullCalendar, Quill, FilePond, Notyf, Leaflet, elFinder), each loaded only on the pages that use it.

You build a component in PHP, print it in your template, and, for server-side data, answer its requests with the same definition.

## Requirements

- PHP 8.2 or later, with `ext-fileinfo` for uploads
- Bootstrap 5.3 (CSS, and `bootstrap.bundle.js` for Modal and Tabs) on the page
- jQuery 3.7 or 4, only on pages with a [File Manager](/components/file-manager)
- Optional: Laravel 11+ or Symfony 7 for the adapters

## Install

```bash
composer require caelrik/ui
```

Then make the bundle (the package's `public/` folder) available to the browser:

::: code-group

```bash [Laravel]
php artisan vendor:publish --tag=caelrik-assets   # copies it to public/vendor/caelrik
```

```bash [Symfony]
# Register Caelrik\Ui\Adapters\Symfony\CaelrikUiBundle in config/bundles.php, then:
php bin/console assets:install                    # copies it to public/bundles/caelrik
```

```bash [Plain PHP]
cp -r vendor/caelrik/ui/public public/vendor/caelrik
```

:::

Publish the assets again after every Caelrik update (Laravel: add `--force`, or the files already there are kept). Releases include the built bundle, so no Node.js is needed.

### Check the setup

One command checks that everything is in place: the PHP extensions, the assets published where the page loads them and from the installed version, and, in Laravel and Symfony, what CSRF protection needs.

::: code-group

```bash [Laravel]
php artisan caelrik:check
```

```bash [Symfony]
php bin/console caelrik:check
```

```bash [Plain PHP]
vendor/bin/caelrik-check                      # assets in public/vendor/caelrik
vendor/bin/caelrik-check web/assets/caelrik   # assets elsewhere
```

:::

```
[ok] PHP 8.4.13
[ok] Extension json
[ok] Extension mbstring
[warning] Extension fileinfo is missing: UploadHandler and the File Manager read the real type of uploaded files with it.
        Install or enable the fileinfo extension if you use it (php.ini: extension=fileinfo).
[ok] Extension iconv
[error] The assets in public/vendor/caelrik are not those of version 0.8.8: 2 files differ (caelrik.css, caelrik.js). They were published from another version, so the PHP and the JavaScript do not match.
        Publish them again after each update: php artisan vendor:publish --tag=caelrik-assets --force
[ok] APP_KEY is set
[ok] Sessions kept (database): Laravel checks the CSRF token Caelrik sends

1 error, 1 warning: fix the errors above.
```

- **What it checks**:
  - the extensions Caelrik needs (`json`, `mbstring`), and those some features need (`fileinfo` for uploads and the File Manager, `iconv` for the task board's new columns);
  - every file of the bundle, published and the same as the installed version's: a missing chunk or assets left from an older version are found;
  - Laravel: an `APP_KEY`, and sessions kept between requests (not `SESSION_DRIVER=array`), without which CSRF tokens fail;
  - Symfony: CSRF protection on (`framework.csrf_protection`).
- **What it cannot see**: the scripts each page loads. Without errors, its last line says them: Bootstrap 5.3 on each page, and jQuery 3.7 or 4 on pages with a File Manager.
- **Its exit code** is 1 when it finds an error, 0 otherwise (warnings included): run it after a deployment, or in CI, to stop on a missing or stale bundle.
- **Assets from the CDN**: add `--cdn`. It checks that the installed version is a release, which the CDN has.

### Or use the CDN or npm

Instead of publishing the assets, load the bundle of the installed version from jsDelivr:

```php
<?= Caelrik\Ui\Assets::tags(Caelrik\Ui\Assets::cdnUrl()) ?>
```

```blade
<x-caelrik-assets :base-url="Caelrik\Ui\Assets::cdnUrl()" />
```

Allow `https://cdn.jsdelivr.net` in `script-src` and `style-src` if you use a [Content Security Policy](./csp). With a JavaScript bundler (Vite, webpack), install it from npm instead:

```bash
npm install @caelrik/ui
```

```js
import '@caelrik/ui';                       // registers the components and starts them
import '@caelrik/ui/caelrik.css';
```

The PHP version and the npm version must match: the components and the bundle change together.

## Load the assets

Load Bootstrap first, then the Caelrik tags in the `<head>`:

::: code-group

```blade [Blade]
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<x-caelrik-assets />
```

```twig [Twig]
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
{{ caelrik_assets() }}
```

```php [Plain PHP]
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<?= Caelrik\Ui\Assets::tags('/vendor/caelrik') ?>
```

:::

The tags are a stylesheet and one ES module (`caelrik.js`). Module scripts are deferred, so they run after Bootstrap.

A page with a [File Manager](/components/file-manager) also loads jQuery, before the Caelrik tags:

```html
<script src="https://cdn.jsdelivr.net/npm/jquery@4.0.0/dist/jquery.min.js" defer></script>
```

## Your first component

<Demo name="grid" :min-height="420" />

<<< @/demos/grid.php

Print it in your template:

::: code-group

```blade [Blade]
<x-caelrik :component="$grid" />
```

```twig [Twig]
{{ caelrik(grid) }}
```

```php [Plain PHP]
<?= $grid ?>
```

:::

The grid works without JavaScript too: PHP renders a real `<table>` with its caption and header scopes, and the bundle turns it into a sortable, searchable, paged grid.

## Next steps

- [How it works](./how-it-works): rendering, options and the JavaScript API.
- [Data endpoints](./data): server-side grids and calendars with `respond()`.
- Set up [plain PHP](./plain-php), [Laravel](./laravel) or [Symfony](./symfony).
- Follow a recipe: [an admin page for records](./recipes/admin-page), [a dashboard](./recipes/dashboard), [a file upload with a preview](./recipes/upload) or [a form in a modal](./recipes/modal-form).
- Browse the [components](../components/).
