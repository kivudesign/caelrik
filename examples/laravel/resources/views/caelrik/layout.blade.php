@php
    // The pages of the example in an admin layout: a sidebar on wide screens, a drawer on phones.
    // <x-caelrik-admin-layout> writes it around the page, so the page stays a Blade section.
    $navigation = \Caelrik\Ui\Components\Navigation::make('example-menu')->label('Examples')
        ->item('Grid', route('caelrik.grid'), icon: 'table')
        ->item('Chart', route('caelrik.chart'), icon: 'bar-chart')
        ->item('Scheduler', route('caelrik.scheduler'), icon: 'calendar-week')
        ->group('Forms', static fn (\Caelrik\Ui\Components\Navigation $group) => $group
            ->item('Form', route('caelrik.form'))
            ->item('Article', route('caelrik.article')), icon: 'ui-checks', collapsible: false)
        ->item('Tabs & modal', route('caelrik.ui'), icon: 'window')
        ->item('Files', route('caelrik.files'), icon: 'folder')
        // The theme builder writes files: only on a local machine.
        ->item('Theme builder', app()->isLocal() ? route('caelrik.theme') : '#', icon: 'palette', visible: app()->isLocal())
        ->current(request()->getPathInfo());

    $layout = \Caelrik\Ui\Components\AdminLayout::make('example')
        ->brand('Caelrik UI', url('/'))
        ->navigation($navigation)
        ->title(trim($__env->yieldContent('title')))
        ->footer('Caelrik UI example for Laravel');
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — Caelrik UI</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
    {{-- The theme saved with the theme builder (CaelrikThemeController), if any. --}}
    @php($savedTheme = \App\Http\Controllers\CaelrikThemeController::saved())
    <x-caelrik-assets :custom-theme="$savedTheme ? asset('css/caelrik-theme.css') : null" />
</head>
<body>
<x-caelrik-admin-layout :layout="$layout">
    @yield('content')
</x-caelrik-admin-layout>
</body>
</html>
