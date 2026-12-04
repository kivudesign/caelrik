<?php

use Caelrik\Ui\Components\OrgChart;
use Caelrik\Ui\Support\Html;

// Rows as they come from a database: an id, the manager's id, a name and a job title.
$people = [
    ['id' => 1, 'parent_id' => null, 'name' => 'Grace Hopper', 'title' => 'Chief executive'],
    ['id' => 2, 'parent_id' => 1, 'name' => 'Ada Lovelace', 'title' => 'Chief technology officer'],
    ['id' => 3, 'parent_id' => 1, 'name' => 'Katherine Johnson', 'title' => 'Chief financial officer'],
    ['id' => 4, 'parent_id' => 1, 'name' => 'Margaret Hamilton', 'title' => 'Head of operations'],
    ['id' => 5, 'parent_id' => 2, 'name' => 'Alan Turing', 'title' => 'Lead engineer'],
    ['id' => 6, 'parent_id' => 2, 'name' => 'Barbara Liskov', 'title' => 'Engineer'],
    ['id' => 7, 'parent_id' => 3, 'name' => 'Dorothy Vaughan', 'title' => 'Accountant'],
    ['id' => 8, 'parent_id' => 4, 'name' => 'Mary Jackson', 'title' => 'Office manager'],
    ['id' => 9, 'parent_id' => 5, 'name' => 'Annie Easley', 'title' => 'Engineer'],
];

return [
    OrgChart::make('company')->label('Company')->fromRows($people)
        ->collapsible()->search()->controls()->selectable(),
    Html::raw('<p id="company-chosen" class="small text-body-secondary" aria-live="polite">'
        . 'Click a person, or their name, to choose them.</p>'
        . '<script>document.getElementById("company").addEventListener("caelrik:select", function (event) {'
        . ' document.getElementById("company-chosen").textContent = "Chosen: " + event.detail.name;'
        . ' });</script>'),
];
