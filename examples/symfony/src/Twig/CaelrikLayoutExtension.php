<?php

declare(strict_types=1);

namespace App\Twig;

use Caelrik\Ui\Components\AdminLayout;
use Caelrik\Ui\Components\Navigation;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The example's admin layout, for base.html.twig: a sidebar of the example's pages on wide
 * screens, a drawer on phones.
 *
 *     {% set layout = caelrik_example_layout(block('title')) %}
 *     {{ caelrik_layout_start(layout) }}{% block content %}{% endblock %}{{ caelrik_layout_end(layout) }}
 */
final class CaelrikLayoutExtension extends AbstractExtension
{
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly RequestStack $requests,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('caelrik_example_layout', $this->layout(...))];
    }

    /**
     * The layout of a page titled $title, its current page marked in the navigation.
     */
    public function layout(string $title): AdminLayout
    {
        $url = fn (string $route): string => $this->urls->generate($route);
        $navigation = Navigation::make('example-menu')->label('Examples')
            ->item('Grid', $url('caelrik_grid'), icon: 'table')
            ->item('Chart', $url('caelrik_chart'), icon: 'bar-chart')
            ->item('Scheduler', $url('caelrik_scheduler'), icon: 'calendar-week')
            ->group('Forms', static fn (Navigation $group) => $group
                ->item('Form', $url('caelrik_form'))
                ->item('Article', $url('caelrik_article')), icon: 'ui-checks', collapsible: false)
            ->item('Tabs & modal', $url('caelrik_ui'), icon: 'window')
            ->item('Files', $url('caelrik_files'), icon: 'folder');
        // The theme builder writes files: only in development.
        if ($this->environment === 'dev') {
            $navigation->item('Theme builder', $url('caelrik_theme'), icon: 'palette');
        }
        $navigation->current($this->requests->getCurrentRequest()?->getPathInfo());

        return AdminLayout::make('example')
            ->brand('Caelrik UI', '/')
            ->navigation($navigation)
            ->title(trim($title))
            ->footer('Caelrik UI example for Symfony');
    }
}
