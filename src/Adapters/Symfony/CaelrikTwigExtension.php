<?php

declare(strict_types=1);

namespace Caelrik\Ui\Adapters\Symfony;

use Caelrik\Ui\Assets;
use Caelrik\Ui\Component;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * {{ caelrik_assets() }} or {{ caelrik_assets(customTheme: '/css/acme.css') }}
 * — load Bootstrap before it, and jQuery on a page with a File Manager.
 * {{ caelrik(grid) }}    — renders any Caelrik component.
 */
final class CaelrikTwigExtension extends AbstractExtension
{
    /**
     * The Twig functions caelrik() and caelrik_assets(), with the URL the bundle's assets are
     * installed at.
     */
    public function __construct(private readonly string $assetsBaseUrl = '/bundles/caelrik')
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('caelrik', $this->render(...), ['is_safe' => ['html']]),
            new TwigFunction('caelrik_assets', $this->assets(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * Twig's caelrik(component): the component's HTML, not escaped again.
     */
    public function render(Component $component): string
    {
        return $component->render();
    }

    /**
     * Twig's caelrik_assets(): the stylesheet and script tags, as Assets::tags() writes them, from
     * the bundle's URL by default.
     */
    public function assets(
        ?string $baseUrl = null,
        ?string $nonce = null,
        string $theme = 'bootstrap',
        ?string $customTheme = null,
    ): string {
        return Assets::tags($baseUrl ?? $this->assetsBaseUrl, $nonce, $theme, $customTheme);
    }
}
