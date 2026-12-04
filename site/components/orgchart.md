# Org chart

People and who they report to, drawn as a tree. Under the drawing it is nested lists, so it needs no chart library. With JavaScript, people are found by name, teams open and close or are shown alone, the people around someone light up, and a person can be chosen. Large organizations load each team when it is opened. Type "engineer" in the demo, then press Enter.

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
- **`labels()`** translates the texts: `team` ("{name}'s team, {count} people"), `teamOne`, `find`, `found`, `foundOne`, `foundNone`, `match`, `expandAll`, `collapseAll`, `focus`, `focused`, `everyone`, `path`, `loading` and `loadFailed`.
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

## Accessibility

- **Nested lists** named by the chart's label: screen readers say how many people each team has and how deep they are ("list, 3 items, level 2"). Pictures are decorative, as the name is written next to them.
- **The buttons** are named after the manager and the size of their team ("Ada Lovelace's team, 3 people"), show the number, and have `aria-expanded`; Show only their team has `aria-pressed`. They are 24px targets.
- **The search** is a labelled field in a search landmark. What it finds, the person it goes to, a team shown alone and a team that cannot be loaded are said in a status region.
- **Outlines are shapes, not only colors**: people found have a thicker border, the one the search is on a dashed outline, the chosen one a thick outline, and someone's team a dashed border. Nothing fades, so every text keeps its contrast.
- **Everything works from the keyboard**: the field, its keys, the buttons, the path, and the names of selectable people.
- **Wide charts scroll sideways** in a named region reached with Tab. **In a narrow container** (under 36rem, such as a phone or a sidebar) the chart becomes an indented list, without sideways scrolling.
- **The lines are borders**, so they stay in forced-colors mode. No inline styles.
- **Without JavaScript**, everyone in the page is shown with their links, the buttons and the field are hidden, and teams not loaded are links.
