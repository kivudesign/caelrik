# Form

Bootstrap forms whose fields are checked in the browser before they are sent, input masks ([Inputmask](https://github.com/RobinHerbots/Inputmask)), server-side errors and old input. Submit the demo empty to see the error summary.

<Demo name="form" :min-height="560" />

<<< @/demos/form.php

## The form

| Method | Default | Use |
|---|---|---|
| `action($url)`, `method('POST')` | the page, `POST` | `PUT`, `PATCH` and `DELETE` are sent as `POST` with a `_method` field (the Laravel and Symfony convention). |
| `csrf($token, $field = '_token')` | none | A hidden CSRF field. |
| `add(Field ...$fields)` |  | The fields, in order. |
| `validate($input)` | | Checks the submitted values against the form's rules, on the server: see [On the server](#on-the-server). |
| `errors([...])` | none | Server-side errors: `field => message` or `field => [messages]`; `address.city` matches `address[city]`, and an error on one item of an array field (`tags.1`) shows under the field. |
| `values($_POST)` | none | Old input after a failed submit (passwords are never refilled). |
| `errorSummary($enabled = true, $title = 'There is a problem')` | off | Lists every error at the top with a link to each field, and moves focus to it after a failed submit. |
| `floatingLabels()` | off | Bootstrap floating labels. |
| `labels([...])` | English | Translates the messages of the form's checks, in the browser and on the server: see [Messages](#messages). |
| `submit($label)` | `'Submit'` | The submit button's label; `null` renders none (e.g. a form whose button is in a modal footer). |

Client-side validation is a convenience: always validate again on the server, with [`validate()`](#on-the-server), and pass the messages to `errors()`.

## Validation

Before the form is sent, the browser checks each field against the rules PHP wrote on it: `required()`, lengths, `min()`, `max()`, `step()`, `pattern()`, e-mail, web address and number fields, `equalTo()`, the number of choices, a date range's end, a key-value list's keys and a signature. No library is loaded for it.

- **An invalid field** gets Bootstrap's `is-invalid`, `aria-invalid` and one message under it, linked with `aria-describedby`; a valid one gets `is-valid`. Once a field has failed, it is checked again as the user corrects it.
- **A failed submit** is stopped. The focus goes to the first invalid field, or to the [error summary](#the-form); a collapsed section or a wizard step with an error opens.
- **A button with `formnovalidate`** (a "Save draft" button) sends the form unchecked.

::: warning The server's check is the one that counts
The browser's check helps users fix their mistakes before they send the form. Anyone can bypass it: change the page in the browser's inspector, turn JavaScript off, or send the request without the page. Check every value again on the server: `validate()` checks the same rules, and `errors()` shows its messages.
:::

### On the server

`validate($input)` checks the submitted values against the form's own rules, as the browser does: the rules are written once, on the fields.

```php
$form = Form::make('signup')->action('/signup')->add(
    Field::text('name')->required()->maxLength(80),
    Field::email('email')->required(),
    Field::select('country', ['fr' => 'France', 'ca' => 'Canada']),
);

$errors = $form->validate($_POST);   // [] or ['email' => 'Enter an e-mail address, such as name@example.com.']
if ($errors !== []) {
    echo $form->errors($errors)->values($_POST);
    return;
}
```

- **The same rules and messages** as the browser's, in the same order: one message per field, its `message()` or the form's `labels()`.
- **What the page does not let users send**: a select's, a radio group's or a checkbox group's value must be one of its choices (a value added in the inspector is refused), a rating one of its stars, and a repeater has from `min()` to `max()` rows. Tags and `remote()` selects take any value.
- **Errors are keyed** as `errors()` reads them: `address.city`, `stay.end`, `headers.2.key`, `lines.2.qty`.
- **Left to you**: file fields, which the [UploadHandler](./upload) checks, and what only the application knows (an e-mail already used, a code to check). Add those messages to the array before `errors()`.

In Laravel, pass `$request->all()`; in Symfony, `$request->request->all()`.

### Messages

Each rule has an English message, the same in the browser and on the server; `labels()` translates them, and a field's `message()` replaces all of its own:

```php
Form::make('signup')->labels([
    'required' => 'Ce champ est obligatoire.',
    'minLength' => 'Saisissez au moins %s caractères.',
]);
```

| Key | Default | `%s` |
|---|---|---|
| `required` | This field is required. | |
| `email` | Enter an e-mail address, such as name@example.com. | |
| `url` | Enter a web address, such as https://example.com. | |
| `number` | Enter a number. | |
| `invalid` | Enter a complete, valid value. (A date or a time the browser cannot read.) | |
| `minLength`, `maxLength` | Enter at least %s characters. / Enter at most %s characters. | the length |
| `min`, `max` | Enter %s or more. / Enter %s or less. | the bound |
| `step` | Enter a value in steps of %s. | the step |
| `pattern` | Enter a value in the format asked for. | |
| `equalTo` | This does not match. | |
| `minChoices`, `maxChoices` | Choose at least %s. / Choose at most %s. | the number |
| `after` | This must be on or after the start. | |
| `choice` | Choose one of the options. (The server's only.) | |
| `minRows`, `maxRows` | Add at least %s. / Keep at most %s. (The server's only: a repeater's rows.) | the number |

A one-time code, a signature and a key-value list have their own messages: `message()`, `signatureLabels()` and `keyValueLabels()` translate them.

### From a script

The form's checks are `form.caelrikValidation`:

| Member | Use |
|---|---|
| `validate()` | Checks every field and shows the result, as a submit does; `true` when the form is valid. |
| `validateField(input)` | Checks one field. |
| `reset()` | Removes every state and message the checks added. |

The form fires `caelrik:invalid` after a failed check (`event.detail.fields`: the invalid fields, each with its `element` and `message`) and `caelrik:valid` after a successful one. On a submit, `caelrik:valid` can be cancelled to send the form another way: `event.preventDefault()`, then send it with `fetch()`.

## Layout

<Demo name="form-layout" :min-height="760" />

<<< @/demos/form-layout.php

| Method | Default | Use |
|---|---|---|
| `columns($count, $breakpoint = 'md')` | `1` | On the form or a section: 1, 2, 3, 4 or 6 columns from a Bootstrap breakpoint (`sm` to `xxl`) up, one column below it. |
| `columnSpan(2)`, `columnSpan('full')` | `1` | On a field or a section: how many columns it takes. |
| `Section::make($heading)` |  | A card with a heading: `h2`, or `h3` in another section. |
| `Section::fieldset($legend)` |  | A fieldset whose legend names its fields for screen readers: for fields that belong together, such as an address. |
| `description($text)` | none | A line under the heading or legend, read with it by screen readers. |
| `collapsible($collapsed = false)` | off | A section the user can open and close (a native `<details>`). It opens by itself when a field inside it has an error, from the server or the browser. |
| `add(...)` |  | Fields and other sections. |

Fields keep their order in the error summary and for screen readers: columns only change where they appear on wide screens.

## Wizard

<Demo name="form-wizard" :min-height="520" />

<<< @/demos/form-wizard.php

`wizard()` shows the form's sections one at a time, as steps, with a step indicator and Back and Next buttons:

- **Next** checks the current step's fields, with the error summary if the form has one, and moves to the next step only if they are valid. Enter in a field means Next, except on the last step.
- **Back** needs no check, and keeps what was typed.
- **The submit button** (`submit($label)`) is on the last step. The whole form is sent at once, like any other form: `validate()` checks it all on the server.
- **After a failed submit**, in the browser or from the server's `errors()`, the form shows the first step with an error.

Each step is a `Section::make()` (not a fieldset, nor collapsible). Inside, use any field, `columns()` and nested sections; hidden fields can stay outside the steps. Translate the texts with `wizard(next: 'Suivant', previous: 'Retour', progress: 'Progression', stepOf: 'Étape %d sur %d : ', completed: 'terminée')`.

On phones, the indicator names only the current step. The wizard needs JavaScript: without it, only the first step shows.

## Repeater

<Demo name="form-repeater" :min-height="620" />

<<< @/demos/form-repeater.php

A repeater is a group of fields the user repeats: order lines, addresses, contacts. Each row submits as `name[key][field]`, here `lines[0][description]`, `lines[0][quantity]`.

| Method | Default | Use |
|---|---|---|
| `Repeater::make($name, $label)` |  | Added to a form or a section like a field. |
| `schema(Field ...$fields)` | **required** | One row's fields, named relative to the row. Any field except files, rich text and hidden fields. |
| `columns()`, and `columnSpan()` on the fields | `1` | The row's layout. `columnSpan()` on the repeater sets its width in the form. |
| `min($n)`, `max($n)` | `0`, none | Remove is disabled at `min`, Add at `max`. `validate()` checks both on the server. |
| `defaultItems($n)` | `1` | How many empty rows a new form starts with (1; at least `min`). |
| `reorderable()` | off | Move up and Move down buttons; rows submit in their order on screen. |
| `value([...])` | none | The rows to edit, e.g. a record's lines: a list of `field => value` arrays. |
| `labels(add:, remove:, up:, down:, item: 'Line %d')`, `help()` | English | Texts; `item` names each row by its position. |

**Keys are kept.** Rows keep their key when others are removed or moved, and new rows count on from the largest key. After a failed submit, the old input, the errors (`lines.3.quantity`) and the error summary all find their row. The keys may skip numbers: use `array_values($request->input('lines'))` for a plain list. An error on the repeater itself (`lines`, e.g. "add at least one line") shows under it.

```php
// Laravel
$request->validate([
    'lines' => ['required', 'array', 'min:1', 'max:10'],
    'lines.*.description' => ['required', 'string'],
    'lines.*.quantity' => ['required', 'integer', 'min:1'],
]);
```

## Fields

```php
Field::text('name')->required()->maxLength(80);
Field::email('email', 'E-mail')->required()->help('We never share your e-mail.');
Field::password('password_confirmation', 'Confirm password')->required()->equalTo('password');
Field::tel('phone')->mask('(999) 999-9999');
Field::number('age')->min(18)->max(120);
Field::select('country', ['fr' => 'France', 'ca' => 'Canada'])->placeholder('Choose...');
Field::checkbox('terms', 'I accept the terms')->required();
Field::textarea('message')->minLength(10);
Field::date('birthday');
Field::hidden('id', 42);
```

Every kind of field:

| Builder | Renders | Section |
|---|---|---|
| `text`, `email`, `password`, `tel`, `number`, `textarea`, `hidden` | Native inputs, with `mask()` for formatted input | Above |
| `date`, `time`, `datetime`, `dateRange` | The browser's pickers; a range is two linked inputs | [Dates, times and ranges](#dates-times-and-ranges) |
| `select` (with `searchable()`, `multiple()`, `remote()`) | A select, or a Tom Select combobox | [Searchable and multiple selects](#searchable-and-multiple-selects) |
| `tags` | Free-text tags with suggestions | [Tags](#tags) |
| `otp` | A one-time code, one input drawn as boxes | [One-time codes](#one-time-codes) |
| `keyValue` | Rows of key-value pairs | [Key-value lists](#key-value-lists) |
| `signature` | A pad to draw on, or a name to type | [Signatures](#signatures) |
| `markdown` | A textarea with a formatting toolbar and a preview | [Markdown](#markdown) |
| `code` | A code editor with syntax colors (CodeMirror 6) | [Code](#code) |
| `radio`, `checkboxes`, `checkbox`, `switch`, `range`, `color`, `rating` | Choice groups, toggles, sliders, color pickers, stars | [Choices, switches, sliders, colors and ratings](#choices-switches-sliders-colors-and-ratings) |
| `editor` | Rich text (Quill) | [Rich text editor](./editor) |
| `file` | A file input, uploads (FilePond) | [File upload](./upload) |
| `file` with `imageEditor()` | A picture cropped, rotated and resized before it is sent | [Editing a picture](./upload#editing-a-picture) |

Every builder takes the field's name (what the form submits: letters, digits, `_`, `-` and `[ ]`, such as `address[city]`) and its label, by default the name made readable (`first_name` gives "First name").

### Every field takes

| Method | Default | Use |
|---|---|---|
| `required($required = true)` | off | Must be filled: the browser and `validate()` check it, and the label shows a mark. |
| `placeholder($placeholder)` | none | A hint inside an empty field, or a select's first, empty choice. Not a label. |
| `help($help)` | none | A short text under the field, read with it by screen readers. |
| `value($value)` | empty | The value at first: a string or a number; a list for a multiple select or checkboxes; `true` to check a checkbox. The form's `values()` take its place after a failed submit. |
| `minLength($length)`, `maxLength($length)` | none | The fewest and most characters of a text, e-mail, password or text area. |
| `min($min)`, `max($max)` | none | The smallest and largest value of a number, range, date or time: a number, `'2026-01-01'`, `'09:00'`. |
| `step($step)` | any | The step of a number, range, date or time: `0.01`, or `900` (15 minutes, in seconds) for a time. |
| `pattern($pattern)` | none | An HTML pattern the value matches, without delimiters: `[A-Z]{2}[0-9]{4}`. |
| `equalTo($fieldName)` | none | The same value as another field (a password confirmation). |
| `mask($mask)` | none | An input mask: `'(999) 999-9999'`, `'99/99/9999'` (9 a digit, a a letter, * either). |
| `message($message)` | the browser's | One error message for every rule of this field, in the browser. |
| `columnSpan($span)` | `1` | The columns it takes in its form or section: a number, or `'full'`. |
| `attribute($name, $value = true)` | | Any other HTML attribute: `autocomplete`, `inputmode`, `data-…`. |

### Dates, times and ranges

<Demo name="form-dates" :min-height="440" />

<<< @/demos/form-dates.php

| Field | Submits |
|---|---|
| `Field::date($name)` | `2026-11-05` |
| `Field::time($name)` | `09:30` (with seconds if `step()` is under 60) |
| `Field::datetime($name)` | `2026-11-05T09:30`, without a time zone: convert it with the user's time zone on the server |
| `Field::dateRange($name, $label, $type = 'date')` | `name[start]` and `name[end]`; `$type` is `date`, `time` or `datetime-local` |

They use the browser's own pickers: keyboard and screen reader support, the user's language and date format, and the native picker on phones, with no JavaScript library. `min()`, `max()` and `step()` limit the choices (`step(900)`: every 15 minutes).

A date range is a fieldset with two inputs, labelled "From" and "To" unless you call `labels($start, $end)`. The end must be on or after the start, and its picker starts at the start date. `value()` and old input take `['start' => …, 'end' => …]`, and a server error on `stay`, `stay.start` or `stay.end` shows under the range.

### Searchable and multiple selects

<Demo name="form-select" :min-height="420" />

<<< @/demos/form-select.php

| Option | Use |
|---|---|
| `searchable()` | The user types to filter the choices ([Tom Select](https://tom-select.js.org)). The original `<select>` still submits the value, so validation and old input work as usual. |
| `multiple()` | Several choices: submits `name[]`, and `value()` takes an array. Searchable, they show as tags with a remove button. |
| `remote($url, value: 'id', label: 'name', limit: 20)` | Loads the choices from your endpoint as the user types: for long lists such as users or products. Makes the select searchable. |

A remote select asks `GET $url?search=ada` and expects `{"data": [{"value": "…", "label": "…"}]}`. Answer with `respond()` on **the same field definition**, which searches and sorts on the label field only, returns at most `limit` choices, and keeps only the value and label of each row:

```php
$author = Field::select('author_id', [$post->author_id => $post->author->name])
    ->remote('/authors/options', value: 'id', label: 'name')
    ->value($post->author_id);

// GET /authors/options?search=ada (Laravel)
return response()->json($author->respond(new EloquentDataSource(User::query(), searchable: ['name']), $request->query()));
```

The choices passed to `select()` are the initial ones: include the selected value, so its label shows before any search. Any [data source](../guide/data#data-sources) works, and the endpoint must check the user's authorization like any other.

### Tags

`Field::tags($name, $suggestions)` takes free text: the user types a tag and presses Enter or a comma, pastes `php, laravel`, or picks a suggestion. It submits `name[]` like a multiple select; `value()` and old input take a list of strings, and tags that are not suggestions are kept.

```php
Field::tags('skills', ['PHP', 'Laravel', 'Vue'])
    ->value($user->skills)   // ['PHP', 'Go']
    ->minTags(1)             // also makes it required
    ->maxTags(5)             // Tom Select stops adding at 5
    ->addText('Add "%s"');   // the line offering a new tag (default "Add %s")
```

A tag that is already there in another case (`php` when `PHP` exists) is not added twice, and Enter never submits the form while a tag is being typed. `remote()` loads the suggestions from your endpoint, as for a select; use `value: 'name'` so the tag's text is submitted.

Tags are user input: `validate()` checks their number (`minTags()`, `maxTags()`), and your own validation what each may be, e.g. `'skills.*' => ['string', 'max:30']` (Laravel). An error on one tag (`skills.1`) shows under the field. Without JavaScript the field is a multiple select of the suggestions and current tags.

### One-time codes

<Demo name="form-otp" :min-height="240" />

<<< @/demos/form-otp.php

`Field::otp($name)` takes a code sent by SMS or e-mail, or shown by an authenticator app. It is **one input**, drawn as a box per character: phones and browsers offer the code they received (`autocomplete="one-time-code"`), pasting `123 456` or `123-456` fills every box, and screen readers announce a single text field. Without JavaScript it is a plain input as wide as the code.

| Option | Use |
|---|---|
| `codeLength(8)` | 4 to 10 characters (6 by default). |
| `alphanumeric()` | Letters and digits (`K7M2QX`), with the letter keyboard on phones, instead of digits only. |
| `message('…')` | Replaces the default "Enter the 6-digit code." message, e.g. to translate it. |

The form is submitted with the button: a complete code is not sent on its own, so the user can check it first. Check the code on the server, and limit the attempts.

### Signatures

<Demo name="form-signature" :min-height="420" />

<<< @/demos/form-signature.php

`Field::signature($name)` is a pad to sign on with a mouse, a finger or a pen, and a **name input**: typing a name draws it on the pad as handwriting. The name input is the way for keyboards and screen readers (drawing a signature depends on the path of the pointer, which no keyboard can give), and anyone can use it.

Either way the field submits a **PNG image** of 600 × 200 pixels, dark ink on a transparent background, as a data URL. `Field::signatureImage()` checks it and returns the PNG bytes, or `null`:

```php
$png = Field::signatureImage($request->input('signature'));
if ($png !== null) {
    Storage::put("signatures/{$contract->id}.png", $png);
}
```

It returns `null` for anything that is not a PNG (whatever the data URL says) and for an image over 500 KB (`signatureImage($value, $maxBytes)` changes the limit). Without JavaScript the pad stays hidden and the typed name is submitted as text: keep it as the signature, or ask again.

| Option | Use |
|---|---|
| `required()` | A drawing or a name is needed. The message is "Draw or type your signature."; `message('…')` replaces it. |
| `signatureLabels([...])` | Translates the texts: `draw` (the instructions), `type` (the name label), `clear` (the button), `empty` and `signed` (the name of the pad, which says whether it is signed). |

The pad looks like a sheet of paper, light with dark ink, in dark mode and in forced colors too. A form shown again with its errors keeps the signature. Signatures are not available in repeaters.

### Markdown

<Demo name="form-markdown" :min-height="460" />

<<< @/demos/form-markdown.php

`Field::markdown($name)` keeps the **native textarea** as the field, so screen readers, spelling, autofill and phone keyboards work as in any textarea, and adds:

- **A formatting toolbar**: bold, italic, heading, link, bulleted and numbered lists, quote and code. Each button styles the selection, or removes the style when it is already there; a list button changes the kind of a list. The toolbar is one tab stop, and the arrow keys, Home and End move between its buttons. **Ctrl+B**, **Ctrl+I** and **Ctrl+K** (⌘ on a Mac) work in the text. Formatting goes through the browser's own editing, so **Undo** undoes it.
- **Write and Preview tabs** (the WAI-ARIA tabs, with the arrow keys). The preview is the Markdown as HTML (GitHub-flavored, by [marked](https://marked.js.org)), sanitized by [DOMPurify](https://github.com/cure53/DOMPurify): no scripts, no event handlers, no `javascript:` links. A field with an error goes back to Write.

It submits the **Markdown text**. Render it on the server with a library that escapes HTML, never as it is:

```php
use League\CommonMark\GithubFlavoredMarkdownConverter;

$html = (new GithubFlavoredMarkdownConverter([
    'html_input' => 'escape',
    'allow_unsafe_links' => false,
]))->convert($post->body);
```

`markdownLabels([...])` translates the texts: `toolbar`, `bold`, `italic`, `heading`, `link`, `bulletList`, `numberedList`, `quote`, `code`, `write`, `preview` and `empty`. marked and DOMPurify (87 KB) are loaded only by forms that have a Markdown field. Without JavaScript it is a plain textarea.

### Code

<Demo name="form-code" :min-height="560" />

<<< @/demos/form-code.php

`Field::code($name)` is a code editor ([CodeMirror 6](https://codemirror.net)): line numbers, syntax colors, matching brackets, folding, search and replace (Ctrl+F), several cursors, and Undo. The textarea stays in the form, out of sight, and keeps the text, so validation, submit and reset work as with any field.

| Option | Use |
|---|---|
| `language('php')` | The colors and indentation of `javascript`, `typescript`, `jsx`, `php`, `html`, `css`, `json`, `sql`, `python`, `markdown` or `xml` (`text` by default). Only that grammar is loaded. |
| `tabIndents()` | Tab indents, as in a code editor. Escape, then Tab, leaves the editor. |
| `codeLabels([...])` | Translates `keys` and `tabKeys`, the text under the editor that says what Tab does. |

**The keyboard**: by default Tab moves to the next field, like in any form, so the editor is never a trap; Ctrl+] and Ctrl+[ indent and outdent, and the text under the editor says so (it describes the editor for screen readers). The editor's text is a multi-line text box named by the label, which takes the field's description, required state and error state; an error moves focus to it.

**Colors** follow the page in light and dark mode, and every syntax color keeps 4.5:1. CodeMirror (400 KB, and each grammar on its own) is loaded only by forms that have a code field. Without JavaScript it is a plain textarea.

Under a Content Security Policy, give `Assets::tags()` a nonce and allow it in `style-src`: CodeMirror injects its stylesheet as a `<style>` element, which takes the nonce from `<meta name="csp-nonce">` (see [Content Security Policy](../guide/csp)).

### Key-value lists

<Demo name="form-key-value" :min-height="320" />

<<< @/demos/form-key-value.php

`Field::keyValue($name)` edits pairs such as metadata, HTTP headers or settings: a row per pair, a Remove button on each row and an Add button. A new form starts with one empty row.

Each row submits as `name[n][key]` and `name[n][value]`. `Field::keyValues()` turns them into a `key => value` array, and `value()` takes such an array (e.g. a JSON column):

```php
// Laravel
$request->validate([
    'headers' => ['array'],
    'headers.*.key' => ['nullable', 'string', 'max:100', 'distinct', 'required_with:headers.*.value'],
    'headers.*.value' => ['nullable', 'string', 'max:500'],
]);
$webhook->headers = Field::keyValues($request->input('headers')); // ['Accept' => 'application/json']
```

`keyValues()` trims the keys, leaves out rows without a key, and keeps the last value of a key used twice. In the browser, a value needs a key and a key is used once: the message shows in the row. An error on one row (`headers.1.key`) shows under the list.

| Option | Use |
|---|---|
| `required()` | At least one pair: the first row needs a key, and the list keeps one row. |
| `keySuggestions([...])` | Keys the key inputs suggest as the user types (a `<datalist>`); other keys are accepted. |
| `keyValueLabels(key:, value:, add:, remove:, missing:, duplicate:)` | The column names, the buttons (`remove` takes the row's position: "Remove row %d") and the two messages, e.g. to translate them. |

Without JavaScript the rows shown can be edited, but Add and Remove need JavaScript. A key-value list also works in a repeater row.

### Choices, switches, sliders, colors and ratings

<Demo name="form-choices" :min-height="600" />

<<< @/demos/form-choices.php

| Field | Renders | Submits |
|---|---|---|
| `Field::radio($name, $choices)` | Radio buttons in a `<fieldset>`, the label as its `<legend>`. `required()` requires a choice. | The chosen value. |
| `Field::checkboxes($name, $choices)` | Checkboxes in a `<fieldset>`. `required()` requires at least one; `value()` takes an array. | `name[]`: the checked values, as an array. |
| `Field::switch($name)` | A checkbox shown as a toggle, announced as a switch. | `1` when on, nothing when off. |
| `Field::range($name)` | A slider; its value is shown after the label. `min()`, `max()` and `step()` default to 0, 100 and 1. | The number. |
| `Field::color($name)` | A color picker. | A hex color, e.g. `#0d6efd`. |
| `Field::rating($name)` | Stars: radio buttons named "1 of 5" to "5 of 5", in a `<fieldset>`. `stars(10)` for 3 to 10 stars. Not required, it has a "No rating" choice to clear it. | The number of stars, or an empty string for no rating. |

`ratingLabels(star: '%d sur %d', clear: 'Aucune note')` translates a rating's texts. `validate()` checks that a rating is one of its stars. The stars use `--caelrik-rating-color`: amber, or yellow in dark mode.

`inline()` puts the choices of a radio or checkbox group on one line. `step()` also works on number, date and time fields.

| Rule or option | Use |
|---|---|
| `required()`, `minLength()`, `maxLength()`, `min()`, `max()` | HTML rules, checked in the browser before the form is sent. |
| `pattern('[A-Z]{2}[0-9]{4}')` | A regular expression, anchored, without delimiters. |
| `equalTo('password')` | Same value as another field. |
| `mask('99/99/9999')` | An input mask. |
| `message('...')` | A custom error message for every rule of the field. |
| `placeholder()`, `help()`, `value()`, `attribute($name, $value)` | Placeholder, help text, value, any attribute. |

## Accessibility

- Every field has a label; help and error texts are linked with `aria-describedby`, and invalid fields get `aria-invalid`.
- Radio and checkbox groups are fieldsets whose legend names the group; every input of an invalid group gets `aria-invalid`.
- A one-time code is a single text input named by its label; the boxes are drawn for sighted users and hidden from assistive technology. The box being filled shows the focus.
- A key-value list is a fieldset named by its label. Each input is named by its column and row ("Key 2", "Value 2"), and each Remove button by its row ("Remove row 2"), renumbered when rows are removed. An added row focuses its key; a removed row passes the focus to the row that takes its place, or to Add.
- A rating is a radio group: arrow keys change it, and each star is announced by its name ("4 of 5"). The focused star shows the focus ring, and each star is a 32 x 32 px target.
- A searchable select is a combobox labelled by the field's label, with its help and error texts; error summary links move focus to it. Its tags' remove buttons are 24 x 24 px.
- A tags field is the same combobox; the line offering a new tag is an option ("Add Rust"), announced like the suggestions.
- A failed submit focuses the first invalid field, or the error summary, which is announced once instead of one message per field.
- Required fields are marked with an asterisk hidden from screen readers, plus `required`.
- Sections are regions named by their heading, fieldsets are groups named by their legend, and a collapsible section's heading is a button that opens it with Enter or Space. Columns never change the reading or tab order.
- A repeater is a fieldset named by its label; each row is a fieldset named "Line 2", renumbered when rows move. Added rows take the focus; a removed row passes it to the row that takes its place, or to Add. The move buttons keep the focus as the row moves.
- A wizard's indicator is a list labelled "Progress" whose current step has `aria-current="step"`, and completed steps say so to screen readers. Moving to a step focuses its heading, read as "Step 2 of 3: Company".
