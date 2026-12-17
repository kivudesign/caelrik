<?php

declare(strict_types=1);

namespace Caelrik\Ui\Adapters\Laravel\View;

use Caelrik\Ui\Components\AdminLayout;
use Illuminate\View\Component;

/**
 * <x-caelrik-admin-layout :layout="$layout"> … </x-caelrik-admin-layout>
 * — an AdminLayout around the page: its slot is the main content (AdminLayout::start() before
 * it, AdminLayout::end() after it), so the page is written in Blade as usual.
 */
final class AdminLayoutComponent extends Component
{
    /**
     * The layout to write around the slot.
     */
    public function __construct(public AdminLayout $layout)
    {
    }

    /**
     * The component's template: the layout's HTML around the slot. The layout's HTML is escaped
     * by the components that write it, so it is printed as it is.
     */
    public function render(): string
    {
        return '{!! $layout->start() !!}{{ $slot }}{!! $layout->end() !!}';
    }
}
