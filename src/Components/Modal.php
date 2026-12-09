<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use Stringable;

/**
 * Bootstrap modal dialog. Bootstrap's JS (the page's bootstrap.bundle) handles opening,
 * focus trapping, Escape and returning focus to the trigger.
 *
 * Content: a string is escaped text; a Stringable (e.g. a Form, or Html::raw()) is HTML.
 */
final class Modal extends Component
{
    private const SIZES = [
        'sm' => 'modal-sm', 'lg' => 'modal-lg', 'xl' => 'modal-xl', 'fullscreen' => 'modal-fullscreen',
    ];
    private const VARIANTS = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark', 'link'];

    private string $title = '';

    private string|Stringable $body = '';

    /** @var list<array{label: string, variant: string, dismiss: bool, attributes: array<string, string|bool|null>}> */
    private array $buttons = [];

    private ?string $size = null;

    private bool $staticBackdrop = false;

    private bool $scrollable = false;

    private bool $centered = false;

    private bool $open = false;

    private string $closeLabel = 'Close';

    public static function name(): string
    {
        return 'modal';
    }

    /**
     * The dialog's heading, which also names it for screen readers ("Contact us").
     *
     * @param string $title The heading.
     */
    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * What the dialog holds.
     *
     * @param string|Stringable $body A text (escaped), or a Stringable: a Form, another component,
     *     Html::raw().
     */
    public function body(string|Stringable $body): self
    {
        $this->body = $body;

        return $this;
    }

    /**
     * Adds a footer button, after the others.
     *
     * @param string $label Its text.
     * @param string $variant primary (the default), secondary, success, danger, warning, info,
     *     light, dark or link.
     * @param bool $dismiss True: it closes the dialog.
     * @param array<string, string|bool|null> $attributes Its other attributes: ['type' => 'submit',
     *     'form' => 'contact'] submits a form placed in the body.
     * @throws InvalidArgumentException When $variant is unknown.
     */
    public function button(
        string $label,
        string $variant = 'primary',
        bool $dismiss = false,
        array $attributes = [],
    ): self {
        if (!in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown button variant "%s".', $variant));
        }

        $this->buttons[] = [
            'label' => $label,
            'variant' => $variant,
            'dismiss' => $dismiss,
            'attributes' => $attributes,
        ];

        return $this;
    }

    /**
     * A secondary footer button that closes the dialog.
     *
     * @param string $label Its text: "Cancel" by default.
     */
    public function cancelButton(string $label = 'Cancel'): self
    {
        return $this->button($label, 'secondary', true);
    }

    /**
     * The dialog's width; Bootstrap's medium by default.
     *
     * @param string $size sm, lg, xl or fullscreen.
     * @throws InvalidArgumentException When $size is unknown.
     */
    public function size(string $size): self
    {
        if (!isset(self::SIZES[$size])) {
            throw new InvalidArgumentException(sprintf(
                'Unknown modal size "%s". Supported: %s.',
                $size,
                implode(', ', array_keys(self::SIZES)),
            ));
        }

        $this->size = $size;

        return $this;
    }

    /**
     * Clicking outside does not close the dialog: for forms, so input is not lost. Escape and the
     * close button still do.
     *
     * @param bool $static True to keep it open on outside clicks.
     */
    public function staticBackdrop(bool $static = true): self
    {
        $this->staticBackdrop = $static;

        return $this;
    }

    /**
     * Scrolls the body inside the dialog, which then fits the screen's height, instead of
     * scrolling the page.
     *
     * @param bool $scrollable True to scroll the body.
     */
    public function scrollable(bool $scrollable = true): self
    {
        $this->scrollable = $scrollable;

        return $this;
    }

    /**
     * Centers the dialog on the screen's height, instead of near the top.
     *
     * @param bool $centered True to center it.
     */
    public function centered(bool $centered = true): self
    {
        $this->centered = $centered;

        return $this;
    }

    /**
     * Opens the dialog when the page loads: to show a form again with its server errors.
     *
     * @param bool $open True to open it.
     */
    public function open(bool $open = true): self
    {
        $this->open = $open;

        return $this;
    }

    /**
     * The accessible name of the × close button: "Close" by default.
     *
     * @param string $label The name ("Fermer").
     */
    public function closeLabel(string $label): self
    {
        $this->closeLabel = $label;

        return $this;
    }

    /**
     * A button that opens this dialog, to print where it belongs. Its HTML is returned: the
     * dialog itself is printed with render().
     *
     * @param string $label Its text.
     * @param string $variant primary (the default), secondary, success, danger, warning, info,
     *     light, dark or link.
     * @param array<string, string|bool|null> $attributes Its other attributes.
     * @throws InvalidArgumentException When $variant is unknown.
     */
    public function trigger(string $label, string $variant = 'primary', array $attributes = []): string
    {
        if (!in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown button variant "%s".', $variant));
        }

        return Html::tag('button', array_merge($attributes, [
            'type' => 'button',
            'class' => 'btn btn-' . $variant,
            'data-bs-toggle' => 'modal',
            'data-bs-target' => '#' . $this->id,
            'aria-haspopup' => 'dialog',
        ]), Html::escape($label));
    }

    public function toArray(): array
    {
        return $this->open ? ['open' => true] : [];
    }

    public function render(): string
    {
        $titleId = $this->id . '-title';

        $header = Html::tag('div', ['class' => 'modal-header'], Html::tag(
            'h2',
            ['class' => 'modal-title fs-5', 'id' => $titleId],
            Html::escape($this->title),
        ) . Html::tag('button', [
            'type' => 'button',
            'class' => 'btn-close',
            'data-bs-dismiss' => 'modal',
            'aria-label' => $this->closeLabel,
        ], ''));

        $footer = '';
        if ($this->buttons !== []) {
            $buttons = '';
            foreach ($this->buttons as $button) {
                $buttons .= Html::tag('button', array_merge(['type' => 'button'], $button['attributes'], [
                    'class' => 'btn btn-' . $button['variant'],
                    'data-bs-dismiss' => $button['dismiss'] ? 'modal' : null,
                ]), Html::escape($button['label']));
            }
            $footer = Html::tag('div', ['class' => 'modal-footer'], $buttons);
        }

        $dialog = Html::tag('div', [
            'class' => Html::classes([
                'modal-dialog',
                $this->size === null ? null : self::SIZES[$this->size],
                $this->scrollable ? 'modal-dialog-scrollable' : null,
                $this->centered ? 'modal-dialog-centered' : null,
            ]),
        ], Html::tag(
            'div',
            ['class' => 'modal-content'],
            $header . Html::tag('div', [
                'class' => 'modal-body',
                // A body that scrolls is reached with Tab, so the arrow keys scroll it.
                'tabindex' => $this->scrollable ? '0' : null,
            ], Html::content($this->body)) . $footer,
        ));

        return Html::tag('div', array_merge($this->rootAttributes(['modal', 'fade', 'caelrik-modal']), [
            'tabindex' => '-1',
            'aria-labelledby' => $titleId,
            'aria-hidden' => 'true',
            // Escape keeps closing the dialog, as users of the WAI-ARIA dialog pattern expect.
            'data-bs-backdrop' => $this->staticBackdrop ? 'static' : null,
        ]), $dialog);
    }
}
