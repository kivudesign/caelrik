<?php

declare(strict_types=1);

namespace Caelrik\Ui\Adapters\Symfony;

use Caelrik\Ui\Assets;
use Caelrik\Ui\Component;
use Caelrik\Ui\Components\AdminLayout;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * {{ caelrik_assets() }} or {{ caelrik_assets(customTheme: '/css/acme.css') }}
 * — load Bootstrap before it.
 * {{ caelrik(grid) }}    — renders any Caelrik component.
 * {{ caelrik_layout_start(layout) }} … {{ caelrik_layout_end(layout) }}
 *                        — an AdminLayout around the page's own blocks.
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
            new TwigFunction('caelrik_layout_start', $this->layoutStart(...), ['is_safe' => ['html']]),
            new TwigFunction('caelrik_layout_end', $this->layoutEnd(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * Twig's caelrik_layout_start(layout): the AdminLayout's HTML before the page's content
     * (AdminLayout::start()), not escaped again.
     */
    public function layoutStart(AdminLayout $layout): string
    {
        return $layout->start();
    }

    /**
     * Twig's caelrik_layout_end(layout): the AdminLayout's HTML after the page's content
     * (AdminLayout::end()), not escaped again.
     */
    public function layoutEnd(AdminLayout $layout): string
    {
        return $layout->end();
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
