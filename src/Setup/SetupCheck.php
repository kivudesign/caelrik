<?php

declare(strict_types=1);

namespace Caelrik\Ui\Setup;

use Caelrik\Ui\Assets;
use Composer\InstalledVersions;
use FilesystemIterator;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Checks that Caelrik UI is set up: the PHP extensions it needs, and the assets (caelrik.css,
 * caelrik.js and their chunks) published where the page loads them, from this version. The
 * commands run it: vendor/bin/caelrik-check, php artisan caelrik:check and
 * php bin/console caelrik:check.
 *
 *     $check = new SetupCheck();
 *     $results = [
 *         ...$check->php(),
 *         ...$check->assets('public/vendor/caelrik', 'cp -r vendor/caelrik/ui/public/. public/vendor/caelrik'),
 *     ];
 *     echo SetupCheck::report($results);
 *     exit(SetupCheck::exitCode($results));
 */
final class SetupCheck
{
    /** Extensions Caelrik UI needs everywhere. */
    public const REQUIRED_EXTENSIONS = ['json', 'mbstring'];

    /**
     * What each page loads before the Caelrik tags, which the check cannot see: said under a
     * report without errors.
     */
    public const PAGE_SCRIPTS = 'On each page, load Bootstrap 5.3 (its CSS and bootstrap.bundle.js) before the'
        . ' Caelrik tags, and jQuery 3.7 or 4 too on pages with a File Manager.';

    /** Extensions some features need, with what needs them. */
    public const OPTIONAL_EXTENSIONS = [
        'fileinfo' => 'UploadHandler and the File Manager read the real type of uploaded files with it',
        'iconv' => 'TaskBoard::newColumn() makes a column\'s key from its name with it',
    ];

    private readonly string $bundle;

    /**
     * A check, against the assets of this package (its public/ directory).
     *
     * @param string|null $bundle The built assets to compare with; null for the package's own.
     */
    public function __construct(?string $bundle = null)
    {
        $this->bundle = rtrim($bundle ?? dirname(__DIR__, 2) . '/public', '/\\');
    }

    /**
     * The installed version of Caelrik UI ("0.8.8"), or null when Composer does not say.
     */
    public static function version(): ?string
    {
        if (!class_exists(InstalledVersions::class) || !InstalledVersions::isInstalled('caelrik/ui')) {
            return null;
        }

        return InstalledVersions::getPrettyVersion('caelrik/ui');
    }

    /**
     * The PHP version and extensions: an error for a required extension that is missing, a
     * warning for an optional one, with what needs it.
     *
     * @param list<string>|null $loaded The loaded extensions; null for PHP's own
     *     (get_loaded_extensions()).
     * @return list<CheckResult>
     */
    public function php(?array $loaded = null): array
    {
        $loaded = array_map('strtolower', $loaded ?? get_loaded_extensions());
        $results = [CheckResult::ok('PHP ' . PHP_VERSION)];
        foreach (self::REQUIRED_EXTENSIONS as $extension) {
            $results[] = in_array($extension, $loaded, true)
                ? CheckResult::ok("Extension $extension")
                : CheckResult::error(
                    "Extension $extension is missing: Caelrik UI needs it.",
                    "Install or enable the $extension extension (php.ini: extension=$extension).",
                );
        }
        foreach (self::OPTIONAL_EXTENSIONS as $extension => $use) {
            $results[] = in_array($extension, $loaded, true)
                ? CheckResult::ok("Extension $extension")
                : CheckResult::warning(
                    "Extension $extension is missing: $use.",
                    "Install or enable the $extension extension if you use it (php.ini: extension=$extension).",
                );
        }

        return $results;
    }

    /**
     * The assets published in $directory: an error when it has none, when files are missing, or
     * when they differ from this version's (published from another version: publish again).
     *
     * @param string $directory Where the page loads them from, on disk: public/vendor/caelrik.
     * @param string $publish The command that publishes them, said in the fix:
     *     "php artisan vendor:publish --tag=caelrik-assets --force".
     * @return list<CheckResult>
     */
    public function assets(string $directory, string $publish): array
    {
        $directory = rtrim($directory, '/\\');
        if (!is_file($this->bundle . '/' . Assets::STYLESHEET)) {
            return [CheckResult::error(
                "This copy of Caelrik UI has no built assets in {$this->bundle}: a development checkout?",
                'Build them: npm install && npm run build. A release installed with Composer has them.',
            )];
        }
        if (!is_dir($directory)) {
            return [CheckResult::error(
                "No assets in $directory: the page cannot load caelrik.css and caelrik.js.",
                "Publish them: $publish",
            )];
        }
        $missing = [];
        $outdated = [];
        foreach ($this->bundleFiles() as $file) {
            $published = $directory . '/' . $file;
            if (!is_file($published)) {
                $missing[] = $file;
            } elseif (sha1_file($published) !== sha1_file($this->bundle . '/' . $file)) {
                $outdated[] = $file;
            }
        }
        $version = self::version();
        $from = $version === null ? 'this version' : "version $version";
        if ($missing !== []) {
            return [CheckResult::error(
                sprintf(
                    '%s missing in %s: %s.',
                    self::count(count($missing), 'asset file is', 'asset files are'),
                    $directory,
                    self::some($missing),
                ),
                "Publish them again: $publish",
            )];
        }
        if ($outdated !== []) {
            return [CheckResult::error(
                sprintf(
                    'The assets in %s are not those of %s: %s (%s). They were published from'
                    . ' another version, so the PHP and the JavaScript do not match.',
                    $directory,
                    $from,
                    self::count(count($outdated), 'file differs', 'files differ'),
                    self::some($outdated),
                ),
                "Publish them again after each update: $publish",
            )];
        }

        return [CheckResult::ok("Assets published in $directory, from $from")];
    }

    /**
     * What Laravel's CSRF protection needs, which checks the X-CSRF-TOKEN header Caelrik's
     * requests send: an application key, and sessions kept between requests.
     *
     * @param string|null $appKey config('app.key').
     * @param string $sessionDriver config('session.driver').
     * @return list<CheckResult>
     */
    public function laravelCsrf(?string $appKey, string $sessionDriver): array
    {
        $results = [];
        $results[] = $appKey === null || trim($appKey) === ''
            ? CheckResult::error(
                'APP_KEY is not set: Laravel cannot encrypt the session, so CSRF tokens fail.',
                'Run: php artisan key:generate',
            )
            : CheckResult::ok('APP_KEY is set');
        $results[] = $sessionDriver === 'array'
            ? CheckResult::warning(
                'Sessions are not kept between requests (SESSION_DRIVER=array): the CSRF token of a'
                . ' request (an action, an inline edit, an upload) will not match the page\'s.',
                'Set SESSION_DRIVER to file, cookie, database or redis outside the tests.',
            )
            : CheckResult::ok("Sessions kept ($sessionDriver): Laravel checks the CSRF token Caelrik sends");

        return $results;
    }

    /**
     * Whether Symfony's CSRF protection is on: Caelrik's requests send the token given to
     * csrf(), which the controllers check with isCsrfTokenValid().
     *
     * @param bool $enabled Whether the security.csrf.token_manager service exists.
     * @return list<CheckResult>
     */
    public function symfonyCsrf(bool $enabled): array
    {
        return [$enabled
            ? CheckResult::ok('CSRF protection is on: check the token in the controllers that receive requests')
            : CheckResult::warning(
                'CSRF protection is off: the token given to csrf() (actions, inline edits, uploads) cannot'
                . ' be made or checked.',
                'Run composer require symfony/security-csrf, and set framework.csrf_protection: true.',
            )];
    }

    /**
     * The assets loaded from the CDN (Assets::cdnUrl()) instead of published: fine for a
     * released version; an error for a development version, which is not on the CDN.
     *
     * @return list<CheckResult>
     */
    public function cdn(): array
    {
        try {
            return [CheckResult::ok('Assets from the CDN: ' . Assets::cdnUrl())];
        } catch (LogicException $exception) {
            return [CheckResult::error(
                $exception->getMessage(),
                'Publish the assets instead, and run the check without --cdn.',
            )];
        }
    }

    /**
     * The results as text, one line each, with the fix under a warning or an error, a line
     * that sums them up and, without errors, what each page loads (PAGE_SCRIPTS).
     *
     * @param list<CheckResult> $results The results.
     */
    public static function report(array $results): string
    {
        $marks = [CheckResult::OK => '[ok]', CheckResult::WARNING => '[warning]', CheckResult::ERROR => '[error]'];
        $text = '';
        foreach ($results as $result) {
            $text .= $marks[$result->status] . ' ' . $result->message . "\n";
            if ($result->fix !== null) {
                $text .= '        ' . $result->fix . "\n";
            }
        }
        $count = static fn (string $status): int => count(array_filter(
            $results,
            static fn (CheckResult $result): bool => $result->status === $status,
        ));
        $errors = $count(CheckResult::ERROR);
        $warnings = $count(CheckResult::WARNING);

        if ($errors > 0) {
            return $text . "\n" . sprintf(
                '%s, %s: fix the errors above.',
                self::count($errors, 'error', 'errors'),
                self::count($warnings, 'warning', 'warnings'),
            ) . "\n";
        }

        return $text . "\n" . ($warnings > 0
            ? sprintf('Caelrik UI is set up, with %s.', self::count($warnings, 'warning', 'warnings'))
            : 'Caelrik UI is set up.') . "\n" . self::PAGE_SCRIPTS . "\n";
    }

    /**
     * The commands' exit code: 1 when a result is an error, else 0.
     *
     * @param list<CheckResult> $results The results.
     */
    public static function exitCode(array $results): int
    {
        foreach ($results as $result) {
            if ($result->status === CheckResult::ERROR) {
                return 1;
            }
        }

        return 0;
    }

    /**
     * The bundle's files, relative to it, source maps left out.
     *
     * @return list<string>
     */
    private function bundleFiles(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->bundle, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($this->bundle) + 1));
            if (!str_ends_with($path, '.map')) {
                $files[] = $path;
            }
        }
        sort($files);

        return $files;
    }

    /**
     * "1 error", "2 errors".
     */
    private static function count(int $count, string $one, string $many): string
    {
        return $count . ' ' . ($count === 1 ? $one : $many);
    }

    /**
     * The first few names of a list, and how many more.
     *
     * @param list<string> $names The names.
     */
    private static function some(array $names): string
    {
        $shown = implode(', ', array_slice($names, 0, 3));

        return count($names) > 3 ? $shown . sprintf(' and %d more', count($names) - 3) : $shown;
    }
}
