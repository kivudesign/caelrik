<?php

declare(strict_types=1);

namespace Caelrik\Ui\Setup;

/**
 * The caelrik-check command, for any PHP app (Laravel and Symfony have caelrik:check):
 *
 *     vendor/bin/caelrik-check                       # assets in public/vendor/caelrik
 *     vendor/bin/caelrik-check web/assets/caelrik    # assets elsewhere
 *     vendor/bin/caelrik-check --cdn                 # assets from the CDN
 *
 * Exit codes: 0 set up (warnings allowed), 1 an error, 2 invalid usage.
 *
 * @internal Used by Caelrik itself: it can change in any release.
 */
final class CheckConsole
{
    public const DEFAULT_DIRECTORY = 'public/vendor/caelrik';

    private const USAGE = <<<'TXT'
        Checks that Caelrik UI is set up: the PHP extensions, and the assets published where the
        page loads them (Assets::tags()), from the installed version.

        Usage:
          caelrik-check [directory]   the assets' directory, on disk (default: public/vendor/caelrik)
          caelrik-check --cdn         the page loads them from the CDN (Assets::cdnUrl())

        TXT;

    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    /**
     * The command, writing its report and its errors to these streams (STDOUT and STDERR).
     *
     * @param resource $out The report.
     * @param resource $err Usage errors.
     */
    public function __construct($out, $err, private readonly SetupCheck $check = new SetupCheck())
    {
        $this->out = $out;
        $this->err = $err;
    }

    /**
     * Runs the check and returns its exit code: 0 set up, 1 an error, 2 invalid usage.
     *
     * @param list<string> $argv Arguments without the script name.
     */
    public function run(array $argv): int
    {
        $options = array_values(array_filter($argv, static fn (string $arg): bool => str_starts_with($arg, '--')));
        $arguments = array_values(array_filter($argv, static fn (string $arg): bool => !str_starts_with($arg, '--')));
        if (in_array('--help', $options, true)) {
            fwrite($this->out, self::USAGE);

            return 0;
        }
        $unknown = array_diff($options, ['--cdn']);
        if ($unknown !== [] || count($arguments) > 1 || ($arguments !== [] && $options !== [])) {
            fwrite($this->err, 'Invalid usage: ' . implode(' ', $argv) . "\n\n" . self::USAGE);

            return 2;
        }
        $directory = $arguments[0] ?? self::DEFAULT_DIRECTORY;
        $results = [
            ...$this->check->php(),
            ...($options === []
                ? $this->check->assets(
                    $directory,
                    'mkdir -p ' . $directory . ' && cp -r vendor/caelrik/ui/public/. ' . $directory,
                )
                : $this->check->cdn()),
        ];
        fwrite($this->out, SetupCheck::report($results));

        return SetupCheck::exitCode($results);
    }
}
