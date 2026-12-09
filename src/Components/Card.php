<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Color;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Url;
use InvalidArgumentException;
use Stringable;

/**
 * A card: a title, text, a picture, content, actions and a footer (Bootstrap's card). With
 * link(), the title is a link whose click area covers the card, while its actions keep
 * working; the card stays one link in the reading order, not a big one. header() puts the
 * title in a box of its own; it, the footer and the border take a color that says what the
 * card is about (an alert, a success), softly or solid.
 *
 *     Card::make('revenue')->title('Revenue')->subtitle('November')
 *         ->text('Up 12% on October.')->link('/reports/revenue')
 *         ->actions(Action::link('export', 'Export', '/reports/revenue.csv'));
 *
 *     Card::make('quota')->title('Storage almost full')->header('warning', solid: true)
 *         ->text('92% of 50 GB used.')->footer('Upgrade before Friday', 'warning')->border('warning');
 */
final class Card extends Component
{
    public const COLORS = Color::NAMES;

    private ?string $title = null;
    private int $headingLevel = 3;
    private ?string $subtitle = null;
    private ?string $text = null;
    private string|Stringable|null $body = null;
    private ?string $imageUrl = null;
    private string $imageAlt = '';
    private ?string $url = null;
    private string|Stringable|null $footer = null;
    private bool $header = false;
    private ?string $headerColor = null;
    private bool $headerSolid = false;
    private ?string $footerColor = null;
    private bool $footerSolid = false;
    private ?string $borderColor = null;

    /** @var list<Action> */
    private array $actions = [];

    public static function name(): string
    {
        return 'card';
    }

    /**
     * The card's title, as a heading.
     *
     * @param string $title The title.
     * @param int $level Its heading level: 2 to 6; 3 by default.
     * @throws InvalidArgumentException When $level is outside 2 to 6.
     */
    public function title(string $title, int $level = 3): self
    {
        if ($level < 2 || $level > 6) {
            throw new InvalidArgumentException('A card title is h2 to h6.');
        }
        $this->title = $title;
        $this->headingLevel = $level;

        return $this;
    }

    /**
     * A line under the title, muted.
     *
     * @param string|null $subtitle The text; null for none.
     */
    public function subtitle(?string $subtitle): self
    {
        $this->subtitle = $subtitle;

        return $this;
    }

    /**
     * A paragraph of text under the title.
     *
     * @param string|null $text The text, escaped; null for none.
     */
    public function text(?string $text): self
    {
        $this->text = $text;

        return $this;
    }

    /**
     * Content under the text: a chart, a list, a form.
     *
     * @param string|Stringable|null $body A component, or Html::raw(); a string is escaped text.
     */
    public function body(string|Stringable|null $body): self
    {
        $this->body = $body;

        return $this;
    }

    /**
     * A picture at the top of the card.
     *
     * @param string|null $url A relative, http or https URL; any other is left out; null for none.
     * @param string $alt What it shows; empty (the default) when it is decorative.
     */
    public function image(?string $url, string $alt = ''): self
    {
        $this->imageUrl = $url === null ? null : Url::safe($url);
        $this->imageAlt = $alt;

        return $this;
    }

    /**
     * Makes the title a link, whose click area covers the card. Actions keep their own clicks.
     *
     * @param string|null $url A relative, http or https URL; any other is left out; null for none.
     */
    public function link(?string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Buttons and links at the bottom of the card, above the link's area.
     *
     * @param Action ...$actions The actions, in order.
     */
    public function actions(Action ...$actions): self
    {
        array_push($this->actions, ...$actions);

        return $this;
    }

    /**
     * Puts the title and subtitle in a header box at the top of the card. Needs a title():
     * render() throws an InvalidArgumentException without.
     *
     * @param string|null $color Tints it: primary, secondary, success, danger, warning, info or dark;
     *     null for the page's colors.
     * @param bool $solid False (the default): a soft tint (Bootstrap's subtle background and
     *     emphasis text). True: filled with the color. Both keep a 4.5:1 contrast.
     * @throws InvalidArgumentException When $color is unknown.
     */
    public function header(?string $color = null, bool $solid = false): self
    {
        $this->header = true;
        $this->headerColor = self::color($color);
        $this->headerSolid = $solid;

        return $this;
    }

    /**
     * A footer under the card's body.
     *
     * @param string|Stringable|null $footer A text, a component or Html::raw(); null for none.
     * @param string|null $color Tints it, as header() does.
     * @param bool $solid True: filled with the color.
     * @throws InvalidArgumentException When $color is unknown.
     */
    public function footer(string|Stringable|null $footer, ?string $color = null, bool $solid = false): self
    {
        $this->footer = $footer;
        $this->footerColor = self::color($color);
        $this->footerSolid = $solid;

        return $this;
    }

    /**
     * The card's border in a color, e.g. with a header of the same color.
     *
     * @param string|null $color primary, secondary, success, danger, warning, info or dark; null for
     *     the page's.
     * @throws InvalidArgumentException When $color is unknown.
     */
    public function border(?string $color): self
    {
        $this->borderColor = self::color($color);

        return $this;
    }

    public function toArray(): array
    {
        return [];
    }

    public function render(): string
    {
        if ($this->header && $this->title === null) {
            throw new InvalidArgumentException("Card \"{$this->id}\": header() needs a title().");
        }
        $heading = '';
        if ($this->title !== null) {
            $title = Html::escape($this->title);
            if ($this->url !== null) {
                $title = Html::tag('a', ['class' => 'stretched-link caelrik-card-link', 'href' => $this->url], $title);
            }
            $heading .= Html::tag(
                'h' . $this->headingLevel,
                ['class' => $this->header ? 'card-title h5 mb-0' : 'card-title h5'],
                $title,
            );
        }
        if ($this->subtitle !== null) {
            $subtitle = Html::escape($this->subtitle);
            // In a header, the subtitle takes the header's color: gray would fail on a tint.
            $class = $this->header ? 'caelrik-card-subtitle mt-1 mb-0 small' : 'card-subtitle mb-2 text-body-secondary';
            $heading .= Html::tag('p', ['class' => $class], $subtitle);
        }
        $body = $this->header ? '' : $heading;
        if ($this->text !== null) {
            $body .= Html::tag('p', ['class' => 'card-text'], Html::escape($this->text));
        }
        if ($this->body !== null) {
            $body .= Html::content($this->body);
        }
        $modals = '';
        if ($this->actions !== []) {
            $buttons = '';
            foreach ($this->actions as $action) {
                $buttons .= $action->render(small: true, modal: false);
                $modals .= $action->renderModal();
            }
            // Above the stretched link, so they can be clicked.
            $body .= Html::tag('div', ['class' => 'caelrik-card-actions'], $buttons);
        }

        $image = $this->imageUrl === null ? '' : Html::tag('img', [
            'class' => 'card-img-top',
            'src' => $this->imageUrl,
            'alt' => $this->imageAlt,
            'loading' => 'lazy',
        ]);
        $header = $this->header ? Html::tag(
            'div',
            ['class' => self::boxClass('card-header', $this->headerColor, $this->headerSolid)],
            $heading,
        ) : '';
        $footer = $this->footer === null ? '' : Html::tag(
            'div',
            ['class' => $this->footerColor === null
                ? 'card-footer text-body-secondary'
                : self::boxClass('card-footer', $this->footerColor, $this->footerSolid)],
            Html::content($this->footer),
        );
        $classes = ['card', 'caelrik-card'];
        if ($this->borderColor !== null) {
            $classes[] = 'border-' . $this->borderColor;
        }

        return Html::tag(
            'div',
            $this->rootAttributes($classes),
            $header . $image . ($body === '' ? '' : Html::tag('div', ['class' => 'card-body'], $body)) . $footer,
        ) . $modals;
    }

    private static function color(?string $color): ?string
    {
        if ($color !== null && !in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown card color "%s"; use one of: %s.',
                $color,
                implode(', ', self::COLORS),
            ));
        }

        return $color;
    }

    // A header or footer box: Bootstrap's neutral one, a soft tint, or a solid fill.
    private static function boxClass(string $box, ?string $color, bool $solid): string
    {
        return match (true) {
            $color === null => $box,
            $solid => "{$box} caelrik-card-colored text-bg-{$color}",
            default => "{$box} caelrik-card-colored bg-{$color}-subtle text-{$color}-emphasis border-{$color}-subtle",
        };
    }
}
