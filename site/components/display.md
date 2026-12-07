# Badges, avatars, chips, tooltips, progress

Small elements for showing states: badges, avatars, chips, tooltips and popovers, progress bars and circles, loaders and skeletons.

<Demo name="display" :min-height="560" />

<<< @/demos/display.php

Badges, avatars, progress, loaders and skeletons are plain HTML: they need no JavaScript and can repeat in every row of a grid. Chips, tooltips and popovers add behavior with JavaScript.

## Badge

```php
Badge::make()->text(3)->color('danger')->pill()->hiddenText('unread messages');
```

- Bootstrap's `text-bg-*` colors keep an AA contrast.
- **`hiddenText()`** completes the badge for screen readers: "3" reads "3 unread messages".

## Avatar

```php
Avatar::make()->person('Ada Lovelace')->image('/avatars/ada.jpg')->size('lg')->status('online');
Avatar::make()->person('Acme')->square();
Avatar::make()->person('Ada Lovelace')->decorative();   // next to the written name
```

- **An image named after the person**: "Ada Lovelace, online" (`labels()` translates the statuses). Next to the person's written name, `decorative()` hides it from screen readers.
- **Without a picture**, or with an unsafe URL, it shows the initials ("AL") on a color picked from the name: the same person always gets the same color.
- **The status dot has a shape as well as a color**: online is filled, away is half filled, busy has a bar, offline is a ring. Sizes: `sm`, `md`, `lg`, `xl`.

## Chip

```php
Chip::make()->label('PHP');                                    // a label
Chip::make()->label('PHP')->removable('skills[]', 'php');      // with a Remove button
Chip::make('remote')->label('Remote')->checkbox('remote', '1', checked: true);   // a filter
```

- **Removable**: the "Remove PHP" button (a 24px target) takes the chip and its hidden field away, so the form posts what is left. Focus moves to the next chip's button, and the removal is announced. A cancelable `caelrik:remove` event comes first. Without JavaScript the button is hidden.
- **A filter chip** is a real checkbox, posted with its form with or without JavaScript. Checked shows a ✓, not only a color.
- `avatar(Avatar::make()->person('Ada'))` adds a small picture.

## Tooltip

```php
Tooltip::make()->text('Saves a draft you can finish later')->trigger($saveButton);
Tooltip::make()->text('A secret that identifies your application')->trigger('API key');
```

- **The [WAI-ARIA tooltip](https://www.w3.org/WAI/ARIA/apg/patterns/tooltip/)**: the control is described by the tooltip and keeps its own name. A tooltip adds to a name; it never replaces the name of an icon button.
- **WCAG 1.4.13**: it shows on hover and focus. The pointer can move onto it, Escape hides it without moving focus, and it stays until the pointer or focus leaves.
- **Plain text** as the trigger becomes focusable, so keyboard users reach its tooltip too.
- **Placement**: `top` (the default) or `bottom`. It flips when there is no room, and slides to stay on screen.
- It needs JavaScript; without it, nothing is shown.

## Popover

```php
Popover::make('pricing-help')
    ->button('?', 'About pricing')      // its text, and its name when the text is a symbol
    ->title('Pricing')
    ->content(Html::raw('<p>Prices include taxes. <a href="/pricing">See all prices</a>.</p>'))
    ->align('end');                     // under the button's end; start by default
```

- **A native disclosure** (`<details>`): it opens and closes without JavaScript.
- With JavaScript, Escape closes it and returns focus to its button, and it closes when focus or a click goes elsewhere.
- The panel follows its button in the reading and tab order, so its links are reached with Tab.

## Progress

```php
Progress::make()->label('Uploading report.pdf')->value(40)->showValue();
Progress::make()->label('Syncing', visible: false);       // no value: indeterminate
Progress::make()->label('Profile complete')->value(3)->max(4)->circle()->showValue();
```

- **The bar is a native `<progress>`**: screen readers announce its value, and it needs no inline style. The circle is an SVG `progressbar` with `aria-valuenow` and `aria-valuetext`.
- **Without a value it is indeterminate**: the bar's segment slides and the circle turns. Both stop for reduced motion.
- **Colors** keep 3:1 against the track (info and warning use darker shades). Sizes: `sm`, `md`, `lg`.

### Following an operation on the server

A progress follows an operation as it runs (an export, an import, a build) by asking the server where it is. Press the button: the request starts the operation, and its answer names the progress that follows it.

<Demo name="progress-live" :min-height="150" />

```php
// Asks /jobs/42 every second (refresh(): 0.25 to 60 seconds) until it is done or has failed.
Progress::make('export')->label('Members report')->value(0)->showValue()
    ->url('/jobs/42')->refresh(1)->status('Waiting for a worker.');

// Or listens to Server-Sent Events: each message's data is the same JSON.
Progress::make('import')->label('Contacts')->circle()->stream('/jobs/43/events');
```

While the page is hidden (another tab, a minimized window), a progress does not ask its URL; it asks at once when the page is shown again.

Each answer is JSON, every key optional:

```json
{"value": 3, "max": 12, "status": "Writing page 4 of 12", "state": "running"}
```

- **`state`** is `running`, `done` or `failed`. Done fills it and stops asking; failed turns it red and stops. A `value` of `null` makes it indeterminate.
- **The status line** under it is a status region: screen readers say each new status, not each new value. `status()` gives the first one. When the server gives none, done and failed say `labels(['done' => …, 'failed' => …])`, "Done" and "Failed" by default.
- **A lost endpoint**: after three failed requests in a row, the progress fails with `labels(['lost' => …])`.
- **Started by an action**: the answer of a request action (`Action::request()`) that has `{"progress": {"id": "export", "url": "/jobs/42"}}` makes that progress follow the operation. Add `"stream": true` for events.
- **From your script**, e.g. from a WebSocket: `Caelrik.updateProgress('export', {value: 40, status: 'Page 40 of 120'})`, or `Caelrik.trackProgress('export', '/jobs/42')` to follow an operation the page started (`{stream: true}` for events).
- **Each change** fires `caelrik:progress` on the progress, with `{value, max, percent, status, state}`: show the report's link once it is done.

An endpoint with plain PHP: the worker that does the operation writes where it is (a table, a cache), and the endpoint reads it.

```php
// GET /jobs/{id}: where the operation is.
$job = $jobs->find($id);
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['value' => $job->pagesWritten, 'max' => $job->pages, 'status' => $job->status, 'state' => $job->state]);

// GET /jobs/{id}/events: the same, as Server-Sent Events, until the operation ends.
header('Content-Type: text/event-stream');
header('Cache-Control: no-store');
do {
    $job = $jobs->find($id);
    echo 'data: ' . json_encode(['value' => $job->pagesWritten, 'max' => $job->pages, 'status' => $job->status,
        'state' => $job->state]) . "\n\n";
    flush();
    sleep(1);
} while ($job->state === 'running' && !connection_aborted());
```

PHP's built-in server (`php -S`) answers one request at a time: an event stream holds it until it ends. Use `url()` there, and `stream()` behind PHP-FPM or a server that answers several requests at once.

## Loader and skeleton

```php
Loader::make()->label('Loading orders')->showLabel()->size('sm');
Skeleton::make()->label('Loading profile')->avatar()->heading()->lines(3);
```

- **Both are status regions** that say what is loading. The spinner and the skeleton's shapes are hidden from screen readers.
- **Reduced motion**: the skeleton stops glowing and the spinner slows down. `Skeleton::still()` never glows.
