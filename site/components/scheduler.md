# Scheduler

A calendar on [FullCalendar 6](https://fullcalendar.io/) (MIT plugins): month, week, day and list views, and events created, moved, resized and deleted through your endpoints, by mouse or keyboard.

<Demo name="scheduler" :min-height="640" />

<<< @/demos/scheduler.php

## Events

An event is an array (or a `Data\Event`) with these keys, in `events()` and in the endpoint's answer:

| Key | | Use |
|---|---|---|
| `title` | **required** | Its name: 1 to 255 characters. |
| `start` | **required** | When it starts: `'2026-11-12'` (a date: an all-day event), `'2026-11-12T09:30:00'` or `'2026-11-12 09:30'`, or a `DateTimeInterface`. |
| `end` | | When it ends, not before `start`. For an all-day event, the day **after** the last one: a two-day event on the 12th and 13th ends on `'2026-11-14'`. |
| `allDay` | | `true` for a whole-day event. By default, true when `start` has no time. |
| `id` | | An int or a string: changes send it back, so your endpoint knows which event changed. |
| `color` | | Its color: `'#0d6efd'` or a color name (`'teal'`). The text on it is black or white, whichever reads better. |
| `url` | | Makes it a link: `http(s)://…`, a path starting with `/`, or `#…`. |
| `extendedProps` | | Your own data, for your scripts: `event.extendedProps` in FullCalendar. |

```php
Scheduler::make('team')->title('Team calendar')->events([
    ['id' => 1, 'title' => 'Sprint review', 'start' => '2026-11-12T14:00:00', 'end' => '2026-11-12T15:00:00'],
    ['id' => 2, 'title' => 'Offsite', 'start' => '2026-11-18', 'end' => '2026-11-20', 'color' => '#198754'],
]);
```

An invalid event (no title or start, an end before its start, a color or URL that is not one of those above) throws an `InvalidArgumentException`.

## Methods

| Method | Default | Use |
|---|---|---|
| `Scheduler::make($id)` | an id of its own | The element's `id`. |
| `title($title)` | `'Calendar'` | The calendar region's accessible name. |
| `view($view)` | `month` | The first view: `month`, `week`, `day` or `list`. |
| `views(...$views)` | all four | The views offered in the toolbar, in order. |
| `date($date)` | today | The date it opens on: `'2026-11-05'` or a `DateTimeInterface`. |
| `firstDay($day)` | the locale's | The first day of the week: 0 (Sunday) to 6; 1 for Monday. |
| `timeZone($timeZone)` | `local` | `local` (the browser's), `UTC`, or an IANA name such as `Europe/Paris`. |
| `locale($locale)` | `en` | The language of the dates and the toolbar: `fr`, `en-GB`, `pt-BR`. |
| `businessHours($start = '09:00', $end = '17:00', $days = [1, 2, 3, 4, 5])` | none | Working hours, highlighted in the week and day views. `$days`: 0 (Sunday) to 6. |
| `slotTimes($min, $max)` | the whole day | The hours shown in the week and day views: `'07:00'`, `'20:00'`. |
| `events($events)` | none | Events written in the page, also listed without JavaScript. See [Events](#events). |
| `url($url)` | none | Loads the events of each range shown from an endpoint, answered by `respond()` ([Data endpoints](../guide/data#scheduler)). |
| `createUrl($url)` | none | Users create events; each is POSTed as JSON to `$url`. |
| `updateUrl($url)` | none | Users move, resize and change events; each change is POSTed as JSON to `$url`. |
| `deleteUrl($url)` | none | Users delete events, after a confirmation; each is POSTed as JSON to `$url`. |
| `csrf($token, $header = 'X-CSRF-TOKEN')` | none | The CSRF token, sent in a header with every change. |
| `labels($labels)` | English | Translates the event dialog and the confirmation: see [Labels](#labels). |
| `respond($source, $query)` | | Answers `url()`'s request: see [Data endpoints](../guide/data#scheduler). |

Times are `HH:MM`. An unknown view, time zone or locale, a time that is not `HH:MM`, or a day outside 0 to 6 throws an `InvalidArgumentException`.

## Editing

With `updateUrl()`, users drag and resize events, or press Enter (or Space, or click) on an event to change its dates in a dialog, which also has a Delete button with `deleteUrl()`. With `createUrl()`, they click a day (or a time in the week and day views) or select several, which opens the same dialog on those dates, with a title to type; the **New event** toolbar button opens it on the current date. Deleting asks first, in an alert dialog whose **Cancel** has the focus. Every change is posted as JSON and rolled back if the server refuses it.

| Endpoint | Receives (JSON, `POST`) | Answers |
|---|---|---|
| `createUrl()` | `{"title", "start", "end", "allDay"}` | `{"data": event}`, the saved event with its `id`; or an error status: the event is removed. |
| `updateUrl()` | `{"id", "title", "start", "end", "allDay"}` | `{"data": event}`; or an error status: the change is rolled back. |
| `deleteUrl()` | `{"id", "title", "start", "end", "allDay"}` | A 2xx status; or an error status: the event stays. |

Each request has the CSRF header given to `csrf()`, and the page's cookies. Read the body with `json_decode(file_get_contents('php://input'), true)` (`$request->json()->all()` in Laravel, `$request->toArray()` in Symfony), check it with `Data\Event::fromArray()`, and check that the user may change that event.

Replace the built-in dialog or confirmation with your own UI by cancelling the event:

```js
calendar.addEventListener('caelrik:scheduler:edit', (event) => {
  event.preventDefault();
  openMyDialog(event.detail.event); // {id, title, start, end, allDay}
});
calendar.addEventListener('caelrik:scheduler:error', (event) => {
  Caelrik.notify('error', `Could not ${event.detail.action} the event.`);
});
```

Events: `caelrik:scheduler:select` (cancelable), `caelrik:scheduler:edit` (cancelable), `caelrik:scheduler:delete` (cancelable) and `caelrik:scheduler:error`.

### Labels

```php
Scheduler::make('agenda')->locale('fr')->labels([
    'createEvent' => 'Nouvel événement',
    'editEvent' => 'Modifier « {title} »',
    'save' => 'Enregistrer',
    'cancel' => 'Annuler',
    'delete' => 'Supprimer',
    'confirmDelete' => 'Supprimer « {title} » ?',
]);
```

Keys: `confirmDelete`, `createEvent`, `editEvent`, `title`, `allDay`, `start`, `end`, `save`, `cancel`, `delete`, `titleRequired`, `startRequired`, `endBeforeStart`.

## Accessibility

- A named region; events are links reachable with Tab.
- Dragging and selecting days are never the only way: the event dialog and the New event button work from the keyboard (WCAG 2.1.1, 2.5.7). The dialog keeps focus, closes with Escape, announces errors on its fields and returns focus to the event.
- Without JavaScript, the events are listed with `<time>` elements.
