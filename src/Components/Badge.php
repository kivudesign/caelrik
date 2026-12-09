<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use Caelrik\Ui\Support\RawHtml;
use InvalidArgumentException;
use Stringable;

/**
 * A badge: a short status or count, in a Bootstrap color with an AA contrast (text-bg-*).
 * A hidden text completes it for screen readers: "3" reads "3 unread messages".
 * Plain HTML, no JavaScript.
 *
 *     Badge::make()->text('3')->color('danger')->pill()->hiddenText('unread messages');
 */
final class Badge extends Component
{
    public const COLORS = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];

    private string $text = '';
    private string $color = 'secondary';
    private bool $pill = false;
    private ?string $hiddenText = null;
    private Icon|RawHtml|null $icon = null;

    public static function name(): string
    {
        return 'badge';
    }

    /**
     * The badge's text: a word ("New") or a count (3).
     *
     * @param string|int $text The text.
     */
    public function text(string|int $text): self
    {
        $this->text = (string) $text;

        return $this;
    }

    /**
     * The badge's color, with a text color that contrasts with it.
     *
     * @param string $color secondary (the default), primary, success, danger, warning, info, light
     *     or dark.
     * @throws InvalidArgumentException When $color is unknown.
     */
    public function color(string $color): self
    {
        if (!in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown badge color "%s".', $color));
        }
        $this->color = $color;

        return $this;
    }

    /**
     * Fully rounded ends, instead of rounded corners.
     *
     * @param bool $pill True for a pill; false (the default) for a badge.
     */
    public function pill(bool $pill = true): self
    {
        $this->pill = $pill;

        return $this;
    }

    /**
     * Read after the text by screen readers only: what the badge counts or means ("3" and
     * "unread messages").
     *
     * @param string|null $text The text; null or '' for none.
     */
    public function hiddenText(?string $text): self
    {
        $this->hiddenText = $text;

        return $this;
    }

    public function toArray(): array
    {
        return [];
    }

    /**
     * An icon before the text, decorative.
     *
     * @param string|Stringable|null $icon A Bootstrap icon's name ('check-circle'), an Icon, HTML
     *     you trust, or null for none.
     */
    public function icon(string|Stringable|null $icon): self
    {
        $this->icon = Icon::from($icon);

        return $this;
    }

    public function render(): string
    {
        $hidden = $this->hiddenText === null || $this->hiddenText === ''
            ? ''
            : Html::tag('span', ['class' => 'visually-hidden'], ' ' . Html::escape($this->hiddenText));

        return Html::tag('span', array_merge($this->attributes, [
            'class' => Html::classes([
                'badge',
                'text-bg-' . $this->color,
                $this->pill ? 'rounded-pill' : null,
                ...$this->classes,
            ]),
        ]), Icon::beside($this->icon, Html::escape($this->text)) . $hidden);
    }
}
