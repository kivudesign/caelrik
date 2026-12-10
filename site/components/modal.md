# Modal

A Bootstrap 5 dialog, labelled by its title, with footer buttons that can submit a form placed in its body.

Each button opens a kind of dialog: a form (a click outside does not close it), a small confirmation in the middle of the window, long content that scrolls under a fixed title and buttons, and a dialog as large as the window.

<Demo name="modal" :min-height="520" />

<<< @/demos/modal.php

## Options

| Method | Default | Use |
|---|---|---|
| `Modal::make($id)` | an id of its own | The dialog's `id`, which buttons name to open it. |
| `title($title)` | | The heading, which also names the dialog. |
| `body($body)` | | Text (escaped) or a `Stringable`: a form, another component, `Html::raw()`. |
| `button($label, $variant = 'primary', $dismiss = false, $attributes = [])` | none | A footer button. `$variant`: a Bootstrap color or `link`. `dismiss: true` closes the dialog; `['type' => 'submit', 'form' => 'contact']` submits a form in the body. |
| `cancelButton($label = 'Cancel')` | none | A secondary button that closes the dialog. |
| `trigger($label, $variant = 'primary', $attributes = [])` | | Returns the HTML of a button that opens it, to print elsewhere. |
| `size($size)` | medium | `sm`, `lg`, `xl` or `fullscreen`. |
| `centered($centered = true)` | off | Centered on the screen's height. |
| `scrollable($scrollable = true)` | off | The body scrolls inside the dialog, instead of the page. |
| `staticBackdrop($static = true)` | off | A click outside does not close it (for forms); Escape and the close button still do. |
| `open($open = true)` | off | Opens it when the page loads, e.g. to show a form again with its server errors. |
| `closeLabel($label)` | `'Close'` | The accessible name of the × button. |

```php
$modal = Modal::make('newsletter')
    ->title('Subscribe')
    ->body($form)                       // Form::make('newsletter-form')->…->submit(null)
    ->cancelButton()
    ->button('Subscribe', 'primary', attributes: ['type' => 'submit', 'form' => 'newsletter-form'])
    ->staticBackdrop()
    ->open($errors !== []);
```

Bootstrap's JavaScript (`bootstrap.bundle.js`) must be on the page.

## Accessibility

Bootstrap's dialog pattern: focus moves into the dialog and stays there, Escape closes it, and focus returns to the trigger. The dialog is named by its title.
