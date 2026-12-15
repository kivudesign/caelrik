# Notification

Toasts on Bootstrap's [toast](https://getbootstrap.com/docs/5.3/components/toasts/) markup and look, from flash messages or from JavaScript. Caelrik's own script places, announces and closes them: no library, and no need for Bootstrap's script.

Each button shows a kind of notification with `Caelrik.notify()`, as after an AJAX request. A success, an information or a warning closes after five seconds; an error stays until it is dismissed.

<Demo name="notification" :min-height="320" />

<<< @/demos/notification.php

## From flash messages

```php
// Laravel: session()->flash('success', 'Saved.');
Notification::make('flash')->fromFlash(session()->only(['success', 'error', 'info', 'warning']));

// Symfony: $this->addFlash('success', 'Saved.');
Notification::make('flash')->fromFlash($request->getSession()->getFlashBag()->all());
```

`fromFlash()` takes `key => message` or `key => [messages]`, and maps common keys (`status` → success, `danger` → error, `notice` → info).

## From JavaScript

```js
const response = await fetch('/profile', { method: 'POST', body });
Caelrik.notify(response.ok ? 'success' : 'error', response.ok ? 'Saved.' : 'Could not save.');
```

## Options

| Method | Default | Use |
|---|---|---|
| `success($message)`, `error()`, `info()`, `warning()` | | Adds a message of that type, always shown as text. |
| `add($type, $message)` | | The same, with the type: `success`, `error`, `info` or `warning`. |
| `fromFlash($flash)` | | Adds a framework's flash messages: key => message (or list). `status` is a success, `danger` an error, `message` and `notice` are info; other keys are left out. |
| `duration($milliseconds)` | `5000` | How long success, info and warning toasts stay; `0` until dismissed. |
| `errorDuration($milliseconds)` | `0` | How long error toasts stay; `0` until dismissed. |
| `position($x, $y)` | `'right'`, `'top'` | `$x`: `left`, `center` or `right`; `$y`: `top` or `bottom`. |
| `dismissible($dismissible = true)` | on | A dismiss button on each toast. |
| `dismissLabel($label)` | `'Dismiss notification'` | The dismiss buttons' accessible name. |

`options()` throws a `LogicException`: toasts have no library options.

## Look

A toast is Bootstrap's `.toast` in its type's color (`--bs-success`, `--bs-danger`, `--bs-info`, `--bs-warning`), with an icon for each type, so the color is not the only sign of it. Restyle them with the classes `.caelrik-toast` and `.caelrik-toast-success` (`-error`, `-info`, `-warning`), and Bootstrap's toast variables (`--bs-toast-bg`, `--bs-toast-color`, `--bs-toast-border-radius`…). The stack is a `.toast-container.caelrik-toasts`.

## Accessibility

- Messages are announced as plain text in a live region: politely, and assertively for errors. The toasts themselves are not live regions, so nothing is read twice, and the same message twice is announced twice.
- Toasts pause while the pointer or keyboard focus is on them (WCAG 2.2.1); errors stay until dismissed.
- Dismiss buttons are named, at least 24 by 24 pixels, and work from the keyboard; the fade is cut when the user asks for reduced motion.
- An element focused from the keyboard behind the toasts is scrolled into the clear; at the edge of the page, the toasts move to the other edge of the screen until focus goes elsewhere (WCAG 2.4.11).
