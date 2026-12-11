<?php

declare(strict_types=1);

namespace Caelrik\Ui\Setup;

/**
 * One line of the setup check (SetupCheck): what was checked, how it went, and what to do
 * when it is not right.
 */
final class CheckResult
{
    public const OK = 'ok';
    public const WARNING = 'warning';
    public const ERROR = 'error';

    /**
     * A result: its status (CheckResult::OK, WARNING or ERROR), what was found, and the fix.
     *
     * @param string $status ok, warning (works, but something may not) or error (something
     *     does not work).
     * @param string $message What was checked and found: "Assets published in public/vendor/caelrik".
     * @param string|null $fix What to do, for a warning or an error; null when nothing is.
     */
    public function __construct(
        public readonly string $status,
        public readonly string $message,
        public readonly ?string $fix = null,
    ) {
    }

    /**
     * Something that works.
     *
     * @param string $message What was found.
     */
    public static function ok(string $message): self
    {
        return new self(self::OK, $message);
    }

    /**
     * Something that works, but may not everywhere: an optional extension that is missing.
     *
     * @param string $message What was found.
     * @param string $fix What to do.
     */
    public static function warning(string $message, string $fix): self
    {
        return new self(self::WARNING, $message, $fix);
    }

    /**
     * Something that does not work: assets that were not published, a required extension.
     *
     * @param string $message What was found.
     * @param string $fix What to do.
     */
    public static function error(string $message, string $fix): self
    {
        return new self(self::ERROR, $message, $fix);
    }
}
