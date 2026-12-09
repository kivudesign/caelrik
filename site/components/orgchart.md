# Org chart

People and who they report to, drawn as a tree. Under the drawing it is nested lists, so it needs no chart library. With JavaScript, people are found by name, teams open and close or are shown alone, the people around someone light up, and a person can be chosen. Large organizations load each team when it is opened, and people can be added, changed, moved to another manager and removed. Type "engineer" in the demo, then press Enter.

<Demo name="orgchart" :min-height="560" />

<<< @/demos/orgchart.php

## Usage

```php
use Caelrik\Ui\Components\OrgChart;

OrgChart::make('team')
    ->label('Engineering')
    ->node('ada', 'Ada Lovelace', 'CTO', url: '/people/ada')
    ->node('alan', 'Alan Turing', 'Lead engineer', parent: 'ada', image: '/avatars/alan.jpg');

// From database rows (arrays or objects): id, parent_id, name and title by default.
OrgChart::make('company')->label('Company')->fromRows($people)->collapsible();
OrgChart::make('company')->label('Company')->fromRows($employees, parent: 'manager_id', image: 'photo_url');
```

- **`node($id, $name, $title, $parent, $image, $url, $teamSize)`**: a person, their manager's id, a picture (their initials otherwise, as in `Avatar`) and a link on their name. People without a manager are at the top; there can be several.
- **`fromRows()`** reads the same fields from rows, with the column names you give.
- **`collapsible()`**: a button on each manager shows or hides their team. It shows the size of the team, everyone under them.
- **`expandLevels(2)`**: how many levels are open at first; deeper teams start hidden (it makes the chart collapsible).
- **`labels()`** translates the texts: `team` ("{name}'s team, {count} people"), `teamOne`, `find`, `found`, `foundOne`, `foundNone`, `match`, `expandAll`, `collapseAll`, `focus`, `focused`, `everyone`, `path`, `loading`, `loadFailed`, and for editing `add`, `change`, `personName`, `jobTitle`, `manager`, `nobody`, `save`, `remove`, `removePerson`, `confirmRemove`, `cancel`, `added`, `changed`, `removed`, `failed` and `invalid`.
- A manager who does not exist, or a loop (A reports to B who reports to A), throws an error that names the people.

### Interaction

```php
OrgChart::make('company')->label('Company')->fromRows($people)
    ->search()->controls()->selectable();
```

- **`search()`** adds a **Find a person** field. Typing finds people by name or job title, whatever their accents and case: they are outlined, their teams open, and the number found is said. **Enter** goes to the next one (**Shift+Enter** to the previous one) and says who it is ("1 of 3: Alan Turing"); **Arrow Down** moves focus to them; **Escape** empties the field.
- **`controls()`** adds **Show every team** and **Hide every team**, and on each manager a button that shows **only their team**. A path above the chart ("Everyone / Grace Hopper / Ada Lovelace") goes back up, one level or to everyone. It makes the chart collapsible.
- **Hovering or focusing a person** outlines them, their managers up to the top (a line) and the people who report to them (a dashed line).
- **`selectable()`**: a click on a person's card, or on their name (a button), sends `caelrik:select` from the chart with `{id, name, title}`, and marks them chosen (`aria-current`). A person with a url keeps their link.

```js
document.getElementById('company').addEventListener('caelrik:select', (event) => {
  showProfile(event.detail.id); // '5'
});
```

`caelrik:toggle` gives a team's list `id` and whether it is `expanded`. Each person's item carries `data-person` with their id.

### Teams loaded when opened

For a large organization, the page holds the first levels, and each team is loaded the first time it is opened:

```php
// The page: the managers, each with the number of people under them.
OrgChart::make('company')->label('Company')
    ->fromRows($managers, teamSize: 'team_size')
    ->teamUrl('/people/{id}/team');

// GET /people/{id}/team: the people who report to {id}, as the same chart.
echo OrgChart::make('company')->label($manager->name . "'s team")
    ->fromRows($reports, teamSize: 'team_size')
    ->teamUrl('/people/{id}/team')
    ->team($id);
```

- **`teamUrl($url)`**: `{id}` is the manager's id. A person with a `teamSize` and no team in the page gets a button with that number; opening it loads the team, which then opens and closes like the others. If it cannot be loaded, the button closes again and says so.
- **`team($managerId)`**: the chart is that person's team; the people who report to them are at the top. The script takes the people from the chart with the same id in the answer, so the endpoint may answer the chart alone or a whole page around it.
- **Without JavaScript**, the team is a link to the same address ("Ada Lovelace's team, 12 people").
- The search finds the people in the page, and Show every team opens the teams already loaded.

### Editing

With endpoints, people are added, changed, moved and removed from the page. PHP checks each request against the chart's people, your code saves it, and the chart is drawn again:

```php
use Caelrik\Ui\Components\OrgChart;
use Caelrik\Ui\Data\InvalidPersonChange;

// The page: the chart, from your saved people.
$chart = OrgChart::make('company')->label('Company')
    ->fromRows($people)
    ->createUrl('/people')
    ->updateUrl('/people/{id}')          // PATCH by default
    ->deleteUrl('/people/{id}')          // DELETE by default
    ->csrf($token);

// POST /people
try {
    $person = $chart->newPerson($_POST);   // NewPerson: name, title, parent
    $id = $staff->add($person);
} catch (InvalidPersonChange $error) {
    http_response_code(422);
    echo json_encode($error->toArray());   // {"message": "..."}
    exit;
}
header('Location: /company', true, 303); // back to the page

// PATCH /people/{id}
$change = $chart->personChange($_POST, $id);  // PersonChange: name, title, parent
```

- **`createUrl($url)`** adds an **Add a person** button. Its form has the name, the job title and **Reports to**, the manager (or nobody, at the top).
- **`updateUrl($url, $method)`** gives each person a **Change** button, a pencil on their card, with the same form. Choosing another manager under Reports to **moves** them, with everyone under them. Reports to lists everyone but the person and the people under them, as they are in the page when the form opens.
- **`deleteUrl($url, $method)`** adds a **Remove** button to each Change form, after a confirmation. Your code removes the person; the people who reported to them usually go to their manager, as the confirmation says. It needs `updateUrl()`.
- **`csrf($token, $field, $header)`** adds the token to every form, and to the header of the requests the script sends.
- **`personChange($input, $id)`** and **`newPerson($input)`** read a form (`$_POST`, `$request->all()`) and check it: a name, a job title of 200 characters at most, and a manager of this chart who is not the person nor under them. They throw `InvalidPersonChange` otherwise; answer it with a 422 and `toArray()`. Its form stays open and its message is read. Check against everyone: build the chart with all your people for it, even when the page shows only the first levels. A chart built without people takes any manager id.
- **The forms' fields**: `name`, `title`, `parent` (the manager's id, empty for the top), with `_method` and the CSRF token.
- **The answer**: the chart rendered again, or a redirect back to its page (the same code serves pages and scripts). The script puts it in place and keeps what the person sees: the teams open or closed (loading again the teams that were loaded), the team shown alone, the search and the person chosen. A person added or moved under a manager is shown: their team opens. The change is said ("Ada Lovelace changed.") and focus returns to the person's pencil, or to their manager's after a removal. It sends `caelrik:orgchartchange` from the chart, with `{action, id, name}` (`action` is `add`, `change` or `remove`).
- **With `teamUrl()`**, a team's endpoint answers the same chart with its endpoints and `team($id, $managerName)`: the people loaded come with their Change forms.
- **Without JavaScript**, the forms open (native popovers) and are sent as pages; the redirect brings the person back to the chart.

The plain PHP example in the repository shows a company kept in the session four ways: a simple chart, a chart with a search and controls, a chart whose teams are loaded when opened, and an editable chart. The endpoints are in `examples/plain/orgchart.php`, the page in `examples/plain/pages/orgchart.php`. Run `php -S localhost:8000 examples/plain/index.php` and open `/org-chart`. This site has no server to save changes, so its demo has no editing.

## Methods

| Method | Default | Use |
|---|---|---|
| `OrgChart::make($id)` | an id of its own | The element's `id`. |
| `label($label)` | **required** | The chart's name: its region and its top list. |
| `node($id, $name, $title = null, $parent = null, $image = null, $url = null, $teamSize = null)` | **one person at least** | A person. `$id` is unique; `$parent` is their manager's id, `null` at the top. `$image` is a picture's URL (initials without one), `$url` links their name. `$teamSize`: see [Teams loaded when opened](#teams-loaded-when-opened). |
| `fromRows($rows, $id = 'id', $parent = 'parent_id', $name = 'name', $title = 'title', $image = null, $url = null, $teamSize = null)` | | People from rows (arrays or objects): each argument names the row's field. |
| `collapsible($collapsible = true)` | off | A button on each manager shows or hides their team. |
| `expandLevels($levels)` | all | Levels open at first: 1 (the top people) or more. |
| `search($search = true)` | off | A field that finds people by name or job title. |
| `controls($controls = true)` | off | Show or hide every team, and show one team only. |
| `selectable($selectable = true)` | off | Choosing a person sends `caelrik:select` with `{id, name, title}`. |
| `teamUrl($url)`, `team($managerId, $managerName = null)` | none | Teams loaded when opened (`{id}` is the manager's id), and the chart such an endpoint answers. |
| `createUrl($url)` | none | An Add a person button, whose form is sent to `$url`. |
| `updateUrl($url, $method = 'PATCH')` | none | A Change form for each person, sent to `$url` (`{id}` is the person's id) with `PATCH`, `PUT` or `POST`. |
| `deleteUrl($url, $method = 'DELETE')` | none | A Remove button in the Change form, sent with `DELETE` or `POST`. Needs `updateUrl()`. |
| `csrf($token, $field = '_token', $header = 'X-CSRF-TOKEN')` | none | The CSRF token, in each form and in the requests' header. |
| `personChange($input, $id)`, `newPerson($input)` | | Read and check a Change or Add form on the server: see [Editing](#editing). |
| `labels($labels)` | English | Translates the texts; `OrgChart::LABELS` lists every key with its English text. |

A chart without a label or a person, or where someone reports to an unknown person, throws a `LogicException` when it renders. A repeated id or an empty name throws an `InvalidArgumentException`.

## Accessibility

- **Nested lists** named by the chart's label: screen readers say how many people each team has and how deep they are ("list, 3 items, level 2"). Pictures are decorative, as the name is written next to them.
- **The buttons** are named after the manager and the size of their team ("Ada Lovelace's team, 3 people"), show the number, and have `aria-expanded`; Show only their team has `aria-pressed`. They are 24px targets.
- **The search** is a labelled field in a search landmark. What it finds, the person it goes to, a team shown alone and a team that cannot be loaded are said in a status region.
- **Outlines are shapes, not only colors**: people found have a thicker border, the one the search is on a dashed outline, the chosen one a thick outline, and someone's team a dashed border. Nothing fades, so every text keeps its contrast.
- **Everything works from the keyboard**: the field, its keys, the buttons, the path, and the names of selectable people.
- **Editing is forms**: each field has its label, the forms are dialogs named by their title ("Change Ada Lovelace"), a Remove is confirmed first, and each result is said in the status region. Moving someone is choosing their manager in a list: nothing has to be dragged.
- **Wide charts scroll sideways** in a named region reached with Tab. **In a narrow container** (under 36rem, such as a phone or a sidebar) the chart becomes an indented list, without sideways scrolling.
- **The lines are borders**, so they stay in forced-colors mode. No inline styles.
- **Without JavaScript**, everyone in the page is shown with their links, the team buttons and the field are hidden, teams not loaded are links, and the editing forms still work.
