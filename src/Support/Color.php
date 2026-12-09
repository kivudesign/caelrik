<?php

declare(strict_types=1);

namespace Caelrik\Ui\Support;

/**
 * The colors a component draws in: Bootstrap's theme colors, light excepted. Each keeps 3:1
 * against the page in light and dark modes; dark is drawn light in dark mode.
 */
final class Color
{
    public const NAMES = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark'];

    private function __construct()
    {
    }
}
