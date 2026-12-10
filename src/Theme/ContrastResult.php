<?php

declare(strict_types=1);

namespace Caelrik\Ui\Theme;

/**
 * The contrast of one color pair of a theme, in one mode.
 */
final class ContrastResult
{
    /**
     * The contrast of a pair: its mode, its tokens and colors, the ratio and its minimum, what the
     * pair is and its WCAG criterion.
     */
    public function __construct(
        public readonly string $mode,
        public readonly string $foreground,
        public readonly string $background,
        public readonly string $foregroundColor,
        public readonly string $backgroundColor,
        public readonly float $ratio,
        public readonly float $minimum,
        public readonly string $label,
        public readonly string $wcag,
    ) {
    }

    /**
     * Whether the pair's contrast ratio reaches its minimum (4.5:1 for text, 3:1 for large text
     * and controls).
     */
    public function passes(): bool
    {
        // WCAG thresholds are not rounded: 4.499:1 fails 4.5:1.
        return $this->ratio >= $this->minimum;
    }

    public function __toString(): string
    {
        return sprintf(
            '%s %s: %s on %s = %.2f:1 (needs %s:1, WCAG %s)',
            $this->passes() ? 'PASS' : 'FAIL',
            $this->mode,
            $this->label,
            $this->backgroundColor,
            floor($this->ratio * 100) / 100, // truncated: 4.497 shows as 4.49, not a failing "4.50"
            rtrim(rtrim(number_format($this->minimum, 1), '0'), '.'),
            $this->wcag,
        );
    }
}
