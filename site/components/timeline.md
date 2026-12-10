# Timeline

An ordered list of events: an order's history, a project's milestones, an activity feed. A live timeline follows what happens on the server and adds each event as it comes.

<Demo name="timeline" :min-height="560" />

<<< @/demos/timeline.php

## Usage

```php
use Caelrik\Ui\Components\Timeline;

Timeline::make('order')
    ->label('Order history')
    ->event('Order placed', new DateTimeImmutable('2026-11-01 09:30'), 'Paid by card.', color: 'success', marker: '✓')
    ->event('Shipped', 'Yesterday', Html::raw('<p>Tracking <a href="/track/1042">TR-1042</a></p>'), icon: 'truck', current: true)
    ->event('Delivered', 'Expected Friday', icon: 'house-check');
```

`event()` takes:

| Argument | |
| --- | --- |
| `title` | The event's name (text). |
| `time` | A date, shown in the `dateFormat()` ("M j, Y" by default) inside a `<time datetime>` element; or a text such as "Yesterday". |
| `content` | Text, or HTML from a component or `Html::raw()`. |
| `color` | The marker's color: `primary`, `secondary`, `success`, `danger`, `warning`, `info`, `dark`. |
| `marker` | A short text in the marker ("✓", "3"). |
| `url` | Makes the title a link (relative, http or https). |
| `current` | The current step. Only one event is current: the last one marked. |
| `icon` | An icon in the marker: a [Bootstrap icon](/guide/icons)'s name (`'truck'`), an `Icon`, or HTML you trust (`Html::raw()`). A marker has a text or an icon, not both. |
| `key` | Names the event, so that a live timeline updates it in place. |

### Events from your data

`event()` adds one event, written out in the page. When the events come from your data (an order's steps, a record's history, the activity of a team), make them as `TimelineEvent` objects and add them with `add()`. A `TimelineEvent` takes the same arguments as `event()`: name them after `content` (`color:`, `icon:`, `current:`, `key:`), since `icon` comes before `url` there.

```php
use Caelrik\Ui\Components\Timeline;
use Caelrik\Ui\Data\TimelineEvent;

// One function turns the order's steps into events.
function orderEvents(Order $order): array
{
    $events = [];
    foreach ($order->steps() as $step) {
        $events[] = new TimelineEvent(
            $step->title,                   // "Shipped"
            $step->reachedAt,               // a DateTimeImmutable, or a text: "Yesterday"
            $step->note,                    // text under the title, or null
            color: $step->done ? 'success' : null,
            icon: $step->icon,              // 'truck'
            current: $step->isCurrent,
            key: $step->key,                // 'shipped': names it for a live timeline
        );
    }

    return $events;
}

// The page: the ... spreads the list into add()'s arguments.
echo Timeline::make('order')->label('Order history')->add(...orderEvents($order));
```

Use `add()` when:

- **the events are in a list**: rows from a database, an API's answer, a log. Build them in a loop, or with `array_map()`, and add them all at once.
- **the page and a live timeline's endpoint show the same events**: the same function makes them for the page (`add()`) and for the endpoint (`answer()`), so they read the same (see [A live timeline](#a-live-timeline)).
- **the events are made elsewhere**: a repository or a service returns them, and the page only shows them.

`add()` keeps their order and adds them after the events already there; call it several times, or mix it with `event()`. Only one event is current: the last one marked, by `add()` or `event()`. `newestFirst()` shows the last added at the top.

## Methods

| Method | Default | Use |
|---|---|---|
| `Timeline::make($id)` | an id of its own | The list's `id`. |
| `label($label)` | none | Names the list for screen readers: "Order history, list, 4 items". |
| `event($title, $time = null, $content = null, $color = null, $marker = null, $url = null, $current = false, $icon = null, $key = null)` | **one event at least**, unless live | Adds an event: see the arguments above. |
| `add(...$events)` | | Adds `TimelineEvent` objects made beforehand, in order (see [Events from your data](#events-from-your-data)). |
| `dateFormat($format)` | `'M j, Y'` | How dates are written, with PHP's `date()` letters. |
| `headingLevel($level)` | paragraphs | Makes the titles headings (2 to 6), to move from event to event with a screen reader's heading keys. |
| `alternate($alternate = true)` | off | The events on both sides of the line, when the timeline is 36rem (576px) wide or more; one side when narrower. Its own width decides, not the screen's: in a narrow column, a card or a frame too. |
| `newestFirst($newestFirst = true)` | off | The newest event at the top, as an activity feed: a live timeline adds its new events there. |
| `limit($limit)` | all | Keeps the last `$limit` events (1 or more): as new ones come, the oldest go. |
| `url($url)`, `refresh($seconds)` | none, `5` | Follows an endpoint, asked every `$seconds` (1 to 300). See [A live timeline](#a-live-timeline). |
| `stream($url)` | none | Follows Server-Sent Events instead of `url()`. |
| `answer($events, $done = false)` | | The JSON `url()`'s endpoint answers. |
| `labels($labels)` | English | Translates `added` (`{title}`), `addedMany` (`{count}`), `current` (`{title}`), `lost` and `retry`. |

A timeline with neither an event nor `url()` or `stream()`, with both `url()` and `stream()`, or with `refresh()` but no `url()`, throws a `LogicException` when it renders.

## A live timeline

A live timeline follows what happens on the server: an order on its way, a build, the activity of a team. Press the button: the request places the order, its answer shows the first step, and the timeline asks the order's steps every second until it is delivered.

<Demo name="timeline-live" :min-height="560" />

```php
// Asks /orders/1042/events every 5 seconds (refresh(): 1 to 300 seconds).
Timeline::make('order')->label('Order 1042')->add(...$events)
    ->url('/orders/1042/events')->refresh(5);

// Or listens to Server-Sent Events: each message is an event, or the same JSON as url()'s answer.
Timeline::make('activity')->label('Activity')->newestFirst()->limit(50)->stream('/activity/events');
```

A live timeline may start empty: its events come from the server. Each answer is JSON:

```json
{"events": [
  {"key": "shipped", "title": "Shipped", "time": "Nov 3, 2026", "datetime": "2026-11-03T08:00:00+00:00",
   "content": "Tracking number TR-1042.", "color": "success", "icon": "<svg …>", "current": true}
], "done": false}
```

- **`events`**: all the events, or only the new ones. An event whose `key` the timeline shows is updated: it is replaced by the new one. An event with a new key, or without a key, is added at the end (at the top with `newestFirst()`).
- **An event** has a `title`, and may have a `time` (the text shown), a `datetime` (for the `<time>` element), a `content` (text) or an `html` (HTML), a `color`, a `marker` or an `icon` (SVG or HTML), a `url` and `current`. HTML and icons are cleaned of scripts (DOMPurify) before they are shown; a link is kept only when it is relative, http or https.
- **`current`**: `"current": true` on an event makes it the current step. `{"current": "shipped"}` moves the current step to the event with that key without sending it again, and `{"current": null}` clears it. An updated event stays current unless the answer names another one.
- **A hidden page** (another tab, a minimized window) is not updated: the timeline asks again at once when the page is shown.
- **`done`**: `{"done": true}` stops asking, or closes the stream: nothing more will come.
- **A lost endpoint**: after three failed requests in a row, or once the stream is closed, a notice under the list says that the timeline could not be updated, with a **Try again** button.
- **Started by an action**: the answer of a request action (`Action::request()`) that has `{"timeline": {"id": "order", "events": [...]}}` adds those events at once, e.g. the comment just posted. With a `"url"` (and `"refresh"` seconds), the timeline follows it; `"stream": true` listens to it as events.
- **From your script**, e.g. from a WebSocket: `Caelrik.updateTimeline('order', {events: [...]})`, or `Caelrik.trackTimeline('order', '/orders/1042/events')` to follow a URL (`{stream: true}` for events).
- **Each change** fires `caelrik:timeline` on the list, with `{added, updated, current}`: the elements of the events added and updated, and the current step.

`TimelineEvent` writes an event as the timeline reads it: its icon as SVG, its dates in the timeline's format. `answer()` writes the whole answer in the timeline's own date format.

```php
// GET /orders/{id}/events: the order's steps, until it is delivered.
$timeline = Timeline::make('order')->dateFormat('H:i');
$events = array_map(static fn (Step $step): TimelineEvent => new TimelineEvent(
    $step->title,
    $step->reachedAt,
    $step->note,
    color: $step->isLast ? 'primary' : 'success',
    icon: $step->icon,
    current: $step->isLast,
    key: $step->key,
), $order->steps());
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode($timeline->answer($events, done: $order->isDelivered()));

// GET /activity/events: each new event as a Server-Sent Event.
header('Content-Type: text/event-stream');
header('Cache-Control: no-store');
foreach ($activity->follow() as $entry) {
    echo (new TimelineEvent($entry->summary, $entry->at, icon: $entry->icon, key: (string) $entry->id))->toEvent();
    flush();
}
```

PHP's built-in server (`php -S`) answers one request at a time: an event stream holds it until it ends. Use `url()` there, and `stream()` behind PHP-FPM or a server that answers several requests at once.

`labels()` changes the texts of a live timeline: `added` ("New: {title}"), `addedMany` ("{count} new events"), `current` ("Now: {title}"), `lost` and `retry`.

## Accessibility

- **An ordered list** (`<ol>`): screen readers say how many events there are and where they are.
- **The current step** has `aria-current="step"`, and its marker has a ring: it is not shown by color alone. Colors, markers and icons are decorative (hidden from screen readers); the title and the text tell the event.
- **Dates** are `<time>` elements with a machine-readable `datetime`.
- **New events are said**: a live timeline has a status region after the list, which says the new events ("New: Shipped", or "4 new events" when many come at once) and a new current step ("Now: Delivered"). Focus does not move. A new event's marker shows once that it is new, without motion when reduced motion is asked for.
- The line is a border, so it stays visible in forced-colors mode. A timeline that is not live works without JavaScript; a live one shows its events from the page and adds the new ones once its script runs.
