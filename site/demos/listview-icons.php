<?php

use Caelrik\Ui\Components\ListView;
use Caelrik\Ui\Support\Html;

// Icons in a list. Each file names its icon and its color by its kind ('icon', 'color'); a file
// with a preview shows it instead, and a kind with no icon or color takes the list's own (a plain
// sheet, in secondary). An item shows its picture or its icon, never both.
$files = [
    ['id' => 1, 'name' => 'Lake Kivu.svg', 'detail' => 'Image · 18 KB', 'preview' => '../images/carousel/lake.svg',
        'icon' => 'file-earmark-image', 'color' => 'info'],
    ['id' => 2, 'name' => 'Annual report 2026.pdf', 'detail' => 'PDF · 2.4 MB', 'preview' => null,
        'icon' => 'file-earmark-pdf', 'color' => 'danger'],
    ['id' => 3, 'name' => 'Budget.xlsx', 'detail' => 'Spreadsheet · 96 KB', 'preview' => null,
        'icon' => 'file-earmark-spreadsheet', 'color' => 'success'],
    ['id' => 4, 'name' => 'Release notes.md', 'detail' => 'Text · 6 KB', 'preview' => null,
        'icon' => 'markdown', 'color' => 'dark'],
    ['id' => 5, 'name' => 'backup.tar', 'detail' => 'Archive · 1.1 GB', 'preview' => null, 'icon' => null,
        'color' => null],
];

$reminders = [
    ['title' => 'Renew the domain', 'when' => 'In 5 days'],
    ['title' => 'Send the quarterly report', 'when' => 'Friday'],
    ['title' => 'Check the backups', 'when' => 'Every Monday'],
];

return [
    Html::raw('<h2 class="h5">An icon for each file, a preview where there is one</h2>'),
    ListView::make('files')
        ->label('Files')
        ->title('name')
        ->description('detail')
        ->image('preview')
        ->icon('file-earmark', field: 'icon', color: 'secondary', colorField: 'color')
        ->pageSize(5)
        ->rows($files),
    Html::raw('<h2 class="h5 mt-4">The same icon on every item, in a color</h2>'),
    ListView::make('reminders')
        ->label('Reminders')
        ->title('title')
        ->meta('when')
        ->icon('bell', color: 'warning')
        ->rows($reminders),
];
