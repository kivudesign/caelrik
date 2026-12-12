<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Support\Arr;
use Caelrik\Ui\Support\Color;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use Caelrik\Ui\Support\RawHtml;
use InvalidArgumentException;
use Stringable;

/**
 * A button that does something: opens a page, or sends a request after an optional
 * confirmation. Use it on its own (a page, a toolbar) or in a Grid's rows (Grid::actions()).
 *
 *     Action::link('edit', 'Edit', '/users/{id}/edit')->icon('pencil');
 *     Action::request('delete', 'Delete', '/users/{id}')->method('DELETE')->variant('danger')
 *         ->confirm('Delete {name}?', 'This cannot be undone.')->csrf($token);
 *
 * `{field}` in the URL, the confirmation and the accessible name is replaced by the row's
 * value (URL-encoded in the URL). A request action is a form: without JavaScript it posts,
 * with the method in `_method` (Laravel and Symfony read it); with JavaScript it asks for
 * confirmation in a dialog, sends the request with fetch and shows the answer's `message`.
 *
 * A request action with a form (form()) opens it in a modal, filled with the row's values,
 * and sends it to its URL instead:
 *
 *     Action::request('edit', 'Edit', '/users/{id}')->method('PATCH')
 *         ->form(Form::make('user-form')->add(Field::text('name')->required()), 'Edit {name}');
 */
final class Action implements Stringable
{
    public const METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];
    public const VARIANTS = Color::NAMES;

    /** Texts of the confirmation dialog and of a failed request. */
    public const LABELS = [
        'cancel' => 'Cancel',
        'failed' => 'The action failed. Try again.',
    ];

    private const PLACEHOLDER = '/\{([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?)\}/';

    private string $method = 'GET';
    private string $variant = 'secondary';
    private bool $solid = false;
    private ?string $confirm = null;
    private ?string $confirmDetail = null;
    private ?string $ariaLabel = null;
    private ?string $csrfToken = null;
    private string $csrfField = '_token';
    private string $csrfHeader = 'X-CSRF-TOKEN';

    /** @var array<string, string> */
    private array $labels = self::LABELS;

    private ?Form $form = null;
    private ?string $formTitle = null;
    private ?string $submitLabel = null;
    private ?string $modalSize = null;
    private Icon|RawHtml|null $icon = null;
    private string $iconPosition = 'start';
    private bool $iconOnly = false;
    private ?string $ajaxTarget = null;

    /** @var list<string> */
    private array $refreshes = [];

    private function __construct(
        private readonly string $name,
        private readonly string $label,
        private readonly string $url,
        private readonly bool $isRequest,
    ) {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid action name "%s".', $name));
        }
    }

    /**
     * A link to a page: an ordinary <a href>.
     *
     * @param string $name The action's name: a letter, then letters, digits, - and _. It names its
     *     element and, in a grid, the action.
     * @param string $label Its text.
     * @param string $url Its URL. In a grid's row, {field} takes the row's value: '/users/{id}'.
     * @throws InvalidArgumentException When $name is invalid.
     */
    public static function link(string $name, string $label, string $url): self
    {
        return new self($name, $label, $url, false);
    }

    /**
     * A request to an endpoint: with JavaScript, sent with fetch (after its confirmation), and its
     * JSON answer's `message` shown in a toast; without, a form that posts. POST unless method()
     * says otherwise.
     *
     * @param string $name The action's name: a letter, then letters, digits, - and _.
     * @param string $label Its text.
     * @param string $url The endpoint. In a grid's row, {field} takes the row's value.
     * @throws InvalidArgumentException When $name is invalid.
     */
    public static function request(string $name, string $label, string $url): self
    {
        $action = new self($name, $label, $url, true);
        $action->method = 'POST';

        return $action;
    }

    /**
     * The request's method. Without JavaScript, the form posts and the method is in `_method`,
     * which Laravel and Symfony read.
     *
     * @param string $method POST (the default), PUT, PATCH or DELETE.
     * @throws InvalidArgumentException When $method is another, or the action is a link.
     */
    public function method(string $method): self
    {
        $method = strtoupper($method);
        if (!$this->isRequest || !in_array($method, self::METHODS, true)) {
            throw new InvalidArgumentException(sprintf(
                'A request action takes one of %s; a link is always GET.',
                implode(', ', self::METHODS),
            ));
        }
        $this->method = $method;

        return $this;
    }

    /**
     * The button's color, outlined unless solid().
     *
     * @param string $variant secondary (the default), primary, success, danger, warning, info or
     *     dark.
     * @throws InvalidArgumentException When $variant is unknown.
     */
    public function variant(string $variant): self
    {
        if (!in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown action variant "%s". Available: %s.',
                $variant,
                implode(', ', self::VARIANTS),
            ));
        }
        $this->variant = $variant;

        return $this;
    }

    /**
     * A filled button instead of an outlined one.
     *
     * @param bool $solid True to fill it.
     */
    public function solid(bool $solid = true): self
    {
        $this->solid = $solid;

        return $this;
    }

    /**
     * Asks before sending the request, in a dialog whose Cancel button has the focus. The confirm
     * button repeats the action's label. Without JavaScript there is no confirmation.
     *
     * @param string $question The dialog's title ("Delete {name}?"); {field} takes the row's value.
     * @param string|null $detail A line under it ("This cannot be undone.").
     */
    public function confirm(string $question, ?string $detail = null): self
    {
        if (!$this->isRequest) {
            throw new InvalidArgumentException('Only a request action can ask for confirmation.');
        }
        $this->confirm = $question;
        $this->confirmDetail = $detail;

        return $this;
    }

    /**
     * An icon beside the label.
     *
     * @param string|Stringable|null $icon A Bootstrap icon's name ('pencil'), an Icon, HTML you trust
     *     (Html::raw()), or null for none.
     * @param string $position start (the default: before the label) or end.
     * @throws InvalidArgumentException When $position is another.
     */
    public function icon(string|Stringable|null $icon, string $position = 'start'): self
    {
        $this->icon = Icon::from($icon);
        $this->iconPosition = Icon::position($position);

        return $this;
    }

    /**
     * Once the request succeeded, these components load their data again: a grid or a list with
     * url() its page of rows, a chart or a gauge with url() its data, a scheduler its events.
     * For an action outside them, such as New member above the grid of members; the actions of a
     * grid's or a list's own rows reload it already. From a script: Caelrik.refresh('members').
     *
     *     Action::request('new', 'New member', '/members')->form($form)->refreshes('members');
     *
     * @param string ...$ids The components' ids, on the same page.
     * @throws InvalidArgumentException When the action is a link, there is no id, or one is not
     *     an id.
     */
    public function refreshes(string ...$ids): self
    {
        if (!$this->isRequest) {
            throw new InvalidArgumentException(sprintf(
                'Action "%s" is a link, which opens another page: refreshes() is for requests.',
                $this->name,
            ));
        }
        if ($ids === []) {
            throw new InvalidArgumentException('refreshes() needs the id of a component.');
        }
        foreach ($ids as $id) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $id) !== 1) {
                throw new InvalidArgumentException(sprintf('Invalid id "%s" to refresh.', $id));
            }
        }
        $this->refreshes = array_values(array_unique($ids));

        return $this;
    }

    /**
     * Updates one element of the page instead of opening a new one: the link's page is fetched
     * in the background, and the element with this id in its answer takes the place of the
     * page's. The address bar follows, so a reload or Back keeps it. Without JavaScript, or when
     * the answer has no such element, the link opens as usual. The request has an
     * X-Caelrik-Target header with the id: a server may answer with that element alone.
     *
     * @param string $target The id of the element to update: a chart, a list, a stat row, a tile.
     * @throws InvalidArgumentException When the action is a request, or $target is not an id.
     */
    public function ajax(string $target): self
    {
        if ($this->isRequest) {
            throw new InvalidArgumentException(sprintf(
                'Action "%s" is a request, sent without leaving the page: ajax() is for links.',
                $this->name,
            ));
        }
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $target) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid ajax target "%s": the id of an element.', $target));
        }
        $this->ajaxTarget = $target;

        return $this;
    }

    /**
     * Shows the icon alone: the label stays the button's name for screen readers, and is shown
     * as a tooltip. Needs an icon().
     *
     * @param bool $iconOnly True for the icon alone.
     */
    public function iconOnly(bool $iconOnly = true): self
    {
        $this->iconOnly = $iconOnly;

        return $this;
    }

    /**
     * The accessible name, when the label alone is ambiguous: "Delete" on every row. In a grid,
     * it is by default the label and the row's title (Grid::rowTitle()).
     *
     * @param string $ariaLabel The name: 'Delete {name}', where {field} takes the row's value.
     */
    public function ariaLabel(string $ariaLabel): self
    {
        $this->ariaLabel = $ariaLabel;

        return $this;
    }

    /**
     * The CSRF token: a hidden field for the form, a header for fetch.
     *
     * @param string $token The token: csrf_token() in Laravel, the token manager's in Symfony.
     * @param string $field The hidden field's name: '_token' by default.
     * @param string $header The header's name: 'X-CSRF-TOKEN' by default.
     */
    public function csrf(string $token, string $field = '_token', string $header = 'X-CSRF-TOKEN'): self
    {
        $this->csrfToken = $token;
        $this->csrfField = $field;
        $this->csrfHeader = $header;

        return $this;
    }

    /**
     * Translates the confirmation dialog's Cancel button and the message of a failed request.
     *
     * @param array<string, string> $labels 'cancel' ("Cancel") and 'failed' ("The action failed. Try
     *     again.").
     * @throws InvalidArgumentException When a key is unknown.
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!array_key_exists($key, self::LABELS)) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown action label "%s". Available: %s.',
                    $key,
                    implode(', ', array_keys(self::LABELS)),
                ));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    /**
     * Opens a form in a modal, instead of sending the request at once: Save sends the form's
     * fields to the action's URL with its method. In a grid's row, the fields take the row's values
     * (fields named like columns).
     * - A 2xx answer closes the modal and shows its `message`; a grid reloads its rows.
     * - A 422 answer with `errors` ({"field": ["..."]}) shows them on the fields.
     * The form's own submit button is left out. Without JavaScript, the button is not shown.
     *
     * @param Form $form The form.
     * @param string|null $title The modal's title; the label by default. {field} takes the row's
     *     value: 'Edit {name}'.
     * @param string|null $submitLabel The send button's text; the label by default.
     * @param string|null $size The modal's size: sm, lg or xl; medium by default.
     * @throws InvalidArgumentException When the action is a link, or $size is unknown.
     */
    public function form(Form $form, ?string $title = null, ?string $submitLabel = null, ?string $size = null): self
    {
        if (!$this->isRequest) {
            throw new InvalidArgumentException(sprintf(
                'Action "%s" opens a form: use Action::request().',
                $this->name,
            ));
        }
        if ($size !== null && !in_array($size, ['sm', 'lg', 'xl'], true)) {
            throw new InvalidArgumentException(sprintf('Unknown modal size "%s". Available: sm, lg, xl.', $size));
        }
        $this->form = $form->submit(null);
        $this->formTitle = $title;
        $this->submitLabel = $submitLabel;
        $this->modalSize = $size;

        return $this;
    }

    /**
     * Whether the action opens a form().
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public function hasForm(): bool
    {
        return $this->form !== null;
    }

    /**
     * The id of the modal that holds the form.
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public function modalId(): ?string
    {
        return $this->form === null ? null : $this->form->getId() . '-modal';
    }

    /**
     * The modal with the form, once per page: render() includes it, unless told not to (a
     * grid renders it once for all its rows).
     */
    public function renderModal(): string
    {
        if ($this->form === null) {
            return '';
        }
        $formId = $this->form->getId();
        $title = $this->formTitle === null || self::placeholdersIn($this->formTitle) !== []
            ? $this->label
            : $this->formTitle;

        return Modal::make((string) $this->modalId())
            // A title for a row ("Edit {name}") is written when the modal opens.
            ->title($title)
            ->body($this->form)
            ->size($this->modalSize ?? 'lg')
            ->cancelButton($this->labels['cancel'])
            ->button($this->submitLabel ?? $this->label, $this->variant, attributes: [
                'type' => 'submit',
                'form' => $formId,
                'data-caelrik-form-submit' => true,
            ])
            ->render();
    }

    /**
     * The action's name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * The action's text.
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * Whether an ariaLabel() was given.
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public function hasAriaLabel(): bool
    {
        return $this->ariaLabel !== null;
    }

    /**
     * Whether the action is a request (Action::request()) rather than a link.
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public function isRequest(): bool
    {
        return $this->isRequest;
    }

    /**
     * The action as a submit button of a grid's bulk form (Grid::bulkActions()): it posts the
     * selected rows to its URL. `{count}` in its confirmation is the number of rows selected;
     * `_method` goes with the button, as each button may have its own.
     *
     * @internal
     */
    public function renderBulkButton(): string
    {
        $labels = $this->labels === self::LABELS ? null : json_encode($this->labels, JSON_THROW_ON_ERROR);

        return Html::tag('button', [
            'type' => 'submit',
            'formaction' => $this->url,
            'name' => $this->method === 'POST' ? null : '_method',
            'value' => $this->method === 'POST' ? null : $this->method,
            'class' => $this->buttonClass() . ' btn-sm',
            'data-caelrik-action' => $this->name,
            'data-method' => $this->method,
            'data-confirm' => $this->confirm,
            'data-confirm-detail' => $this->confirmDetail,
            'data-csrf-header' => $this->csrfToken === null ? null : $this->csrfHeader,
            'data-labels' => $labels,
            'data-caelrik-refresh' => $this->refreshes === [] ? null : implode(' ', $this->refreshes),
            'title' => $this->iconOnly ? $this->label : null,
        ], $this->labelHtml());
    }

    /**
     * The hidden CSRF field, or an empty string without a token.
     *
     * @internal
     */
    public function renderCsrfField(): string
    {
        if ($this->csrfToken === null) {
            return '';
        }

        return Html::tag('input', ['type' => 'hidden', 'name' => $this->csrfField, 'value' => $this->csrfToken]);
    }

    /**
     * The row fields this action reads, from its URL, confirmation and accessible name.
     *
     * @return list<string>
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public function fields(): array
    {
        return array_values(array_unique(self::placeholdersIn(
            $this->url . ' ' . $this->confirm . ' ' . $this->confirmDetail . ' ' . $this->ariaLabel
            . ' ' . $this->formTitle,
        )));
    }

    /**
     * The action, for a grid that renders rows in JavaScript (server-side mode).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'label' => $this->label,
            'url' => $this->url,
            'request' => $this->isRequest,
            'method' => $this->method,
            'className' => $this->buttonClass(),
            'confirm' => $this->confirm,
            'confirmDetail' => $this->confirmDetail,
            'ariaLabel' => $this->ariaLabel,
            // The icon's HTML as render() writes it; action.js places it as PHP does.
            'icon' => $this->icon === null
                ? null
                : Icon::html($this->icon, $this->iconOnly ? null : 'caelrik-icon-' . $this->iconPosition),
            'iconPosition' => $this->icon === null || $this->iconPosition === 'start' ? null : $this->iconPosition,
            'iconOnly' => $this->icon !== null && $this->iconOnly,
            'ajax' => $this->ajaxTarget,
            'refresh' => $this->refreshes === [] ? null : implode(' ', $this->refreshes),
            'csrf' => $this->csrfToken === null ? null : [
                'token' => $this->csrfToken,
                'field' => $this->csrfField,
                'header' => $this->csrfHeader,
            ],
            'labels' => $this->labels === self::LABELS ? null : $this->labels,
            'form' => $this->form === null ? null : [
                'modal' => $this->modalId(),
                'title' => $this->formTitle ?? $this->label,
                'fields' => $this->formFields(),
            ],
        ], static fn (mixed $value): bool => $value !== null && $value !== false);
    }

    /**
     * The action for a row: `{field}` takes the row's values.
     *
     * @param array<string, mixed> $row
     * @param string|null $ariaLabel An accessible name used when ariaLabel() was not set.
     * @param bool $modal With a form: render the modal too (once per page).
     */
    public function render(array $row = [], bool $small = false, ?string $ariaLabel = null, bool $modal = true): string
    {
        $text = static fn (string $template): string => self::fill($template, $row, false);
        $name = $this->ariaLabel !== null ? $text($this->ariaLabel) : $ariaLabel;
        $class = $this->buttonClass() . ($small ? ' btn-sm' : '');
        $label = $this->labelHtml();
        $url = self::fill($this->url, $row, true);
        $title = $this->iconOnly ? $this->label : null;

        if (!$this->isRequest) {
            $attributes = [
                'href' => $url,
                'class' => $class,
                'aria-label' => $name,
                'title' => $title,
                'data-caelrik-ajax' => $this->ajaxTarget,
            ];

            return Html::tag('a', $attributes, $label);
        }

        $fields = '';
        if ($this->method !== 'POST') {
            $fields .= Html::tag('input', ['type' => 'hidden', 'name' => '_method', 'value' => $this->method]);
        }
        if ($this->csrfToken !== null) {
            $token = ['type' => 'hidden', 'name' => $this->csrfField, 'value' => $this->csrfToken];
            $fields .= Html::tag('input', $token);
        }

        $labels = $this->labels === self::LABELS ? null : json_encode($this->labels, JSON_THROW_ON_ERROR);

        return Html::tag('form', [
            'method' => 'post',
            'action' => $url,
            'class' => 'caelrik-action',
            'data-caelrik-action' => $this->name,
            'data-method' => $this->method,
            'data-confirm' => $this->confirm === null ? null : $text($this->confirm),
            'data-confirm-detail' => $this->confirmDetail === null ? null : $text($this->confirmDetail),
            'data-csrf-header' => $this->csrfToken === null ? null : $this->csrfHeader,
            'data-labels' => $labels,
            'data-caelrik-form-modal' => $this->modalId(),
            'data-caelrik-refresh' => $this->refreshes === [] ? null : implode(' ', $this->refreshes),
            'data-title' => $this->form === null ? null : $text($this->formTitle ?? $this->label),
            'data-values' => $this->form === null ? null : json_encode(
                $this->formValues($row),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT,
            ),
        ], $fields . Html::tag('button', [
            'type' => 'submit',
            'class' => $class,
            'aria-label' => $name,
            'title' => $title,
            'aria-haspopup' => $this->form === null ? null : 'dialog',
        ], $label)) . ($modal ? $this->renderModal() : '');
    }

    /**
     * The form's field names.
     *
     * @return list<string>
     */
    private function formFields(): array
    {
        return $this->form === null ? [] : array_values(array_unique(array_map(
            static fn (Form\Field $field): string => $field->getName(),
            $this->form->getFields(),
        )));
    }

    /**
     * The row's values for the form's fields: dates as Y-m-d H:i:s, others as they are.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formValues(array $row): array
    {
        $values = [];
        foreach ($this->formFields() as $field) {
            // A field the row does not have keeps the form's own value.
            if (!array_key_exists($field, $row) && Arr::get($row, $field) === null) {
                continue;
            }
            $value = Arr::get($row, $field);
            $values[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;
        }

        return $values;
    }

    public function __toString(): string
    {
        return $this->render();
    }

    /**
     * The button's content: the label, with its icon; or the icon alone and the label for
     * screen readers (iconOnly()).
     */
    private function labelHtml(): string
    {
        if ($this->iconOnly && $this->icon === null) {
            throw new InvalidArgumentException(sprintf('Action "%s" is iconOnly() without an icon().', $this->name));
        }
        if ($this->iconOnly) {
            return Icon::beside($this->icon, '')
                . Html::tag('span', ['class' => 'visually-hidden'], Html::escape($this->label));
        }

        return Icon::beside($this->icon, Html::escape($this->label), $this->iconPosition);
    }

    private function buttonClass(): string
    {
        return 'btn caelrik-action-button btn-' . ($this->solid ? '' : 'outline-') . $this->variant;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fill(string $template, array $row, bool $encode): string
    {
        $replace = static function (array $match) use ($row, $encode): string {
            $value = Arr::toText(Arr::get($row, $match[1]));

            return $encode ? rawurlencode($value) : $value;
        };

        return (string) preg_replace_callback(self::PLACEHOLDER, $replace, $template);
    }

    /**
     * @return list<string>
     */
    private static function placeholdersIn(string $template): array
    {
        preg_match_all(self::PLACEHOLDER, $template, $matches);

        return $matches[1];
    }
}
