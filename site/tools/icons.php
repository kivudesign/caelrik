<?php

/**
 * The list of icons of the documentation (npm run docs:icons, run before docs:dev and
 * docs:build): the Bootstrap Icons installed with Caelrik (twbs/bootstrap-icons), as the Icons
 * guide shows and searches them.
 *
 *   site/public/icons/icons.json   {version, icons: [{name, categories, tags, svg}]}, svg being the
 *                                  shapes inside the icon's <svg viewBox="0 0 16 16">
 *
 * The names are the files of the icons/ folder: every one of them works with Icon::make() and
 * the components' icon arguments. Their categories and tags come from the package's own pages.
 */

declare(strict_types=1);

use Composer\InstalledVersions;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

$package = InstalledVersions::getInstallPath('twbs/bootstrap-icons');
if ($package === null || !is_dir($package . '/icons')) {
    fwrite(STDERR, "Bootstrap Icons are missing: run composer install first.\n");
    exit(1);
}

// The tags and categories of an icon page: "categories:" and "tags:" lists in its front matter.
$meta = static function (string $file): array {
    $lists = ['categories' => [], 'tags' => []];
    if (!is_file($file)) {
        return $lists;
    }
    $list = null;
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
        if ($index > 0 && trim($line) === '---') {
            break;
        }
        if (preg_match('/^(categories|tags):\s*$/', $line, $match) === 1) {
            $list = $match[1];
        } elseif ($list !== null && preg_match('/^\s+-\s+(.+)$/', $line, $match) === 1) {
            $lists[$list][] = trim($match[1], " \"'");
        } elseif (preg_match('/^\S/', $line) === 1) {
            $list = null;
        }
    }

    return $lists;
};

$icons = [];
foreach (glob($package . '/icons/*.svg') ?: [] as $svg) {
    $name = basename($svg, '.svg');
    // The shapes of the icon, as the page draws them inside its own <svg>.
    $shapes = preg_replace('~^.*?<svg[^>]*>|</svg>\s*$~s', '', (string) file_get_contents($svg));
    $icons[] = ['name' => $name] + $meta($package . '/docs/content/icons/' . $name . '.md')
        + ['svg' => trim((string) $shapes)];
}
usort($icons, static fn (array $a, array $b): int => strnatcmp($a['name'], $b['name']));

$public = __DIR__ . '/../public/icons';
if (!is_dir($public)) {
    mkdir($public, 0755, true);
}
file_put_contents($public . '/icons.json', json_encode([
    'version' => ltrim((string) InstalledVersions::getPrettyVersion('twbs/bootstrap-icons'), 'v'),
    'icons' => $icons,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

echo count($icons) . " icons written to site/public/icons/.\n";
