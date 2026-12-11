<?php

declare(strict_types=1);

namespace Caelrik\Ui\Data;

use Caelrik\Ui\Components\Timeline;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use Caelrik\Ui\Support\RawHtml;
use Caelrik\Ui\Support\Url;
use DateTimeInterface;
use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * An event of a Timeline (Components\Timeline): what Timeline::event() adds, and what a live
 * timeline reads from its url(), its stream() or Caelrik.updateTimeline():
 *
 *     {"key": "shipped", "title": "Shipped", "time": "Nov 3, 2026", "datetime": "2026-11-03T08:00:00+00:00",
 *      "icon": "<svg …>", "color": "success", "current": true}
 *
 *     echo json_encode(['events' => [new TimelineEvent('Shipped', $date, icon: 'truck', key: 'shipped')]]);
 *     echo (new TimelineEvent('Delivered', 'Just now', key: 'delivered', current: true))->toEvent();
 *
 * An event with a key that the timeline already shows is updated in place; a new one is added.
 */
final class TimelineEvent implements JsonSerializable
{
    public readonly Icon|RawHtml|null $icon;
    public readonly ?string $url;

    /**
     * An event of a timeline: its title (required), when, what happened, and how its marker looks.
     *
     * @param DateTimeInterface|string|null $time A date (shown in the timeline's date format, in a
     *                                            <time> element) or a text ("Yesterday").
     * @param string|Stringable|null $content Text, or HTML from a component or Html::raw().
     * @param string|null $color primary, secondary, success, danger, warning, info or dark.
     * @param string|null $marker A short text in the marker ("✓", "3").
     * @param string|Stringable|null $icon An icon in the marker: a Bootstrap icon's name ('truck'),
     *                                     an Icon, or trusted HTML. Not with a marker text.
     * @param string|null $url Makes the title a link (relative, http or https).
     * @param bool $current The current step.
     * @param string|null $key Names the event, so that a live timeline updates it in place.
     */
    public function __construct(
        public readonly string $title,
        public readonly DateTimeInterface|string|null $time = null,
        public readonly string|Stringable|null $content = null,
        public readonly ?string $color = null,
        public readonly ?string $marker = null,
        string|Stringable|null $icon = null,
        ?string $url = null,
        public readonly bool $current = false,
        public readonly ?string $key = null,
    ) {
        if (trim($title) === '') {
            throw new InvalidArgumentException('A timeline event needs a title.');
        }
        if ($color !== null && !in_array($color, Timeline::COLORS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown timeline color "%s".', $color));
        }
        if ($marker !== null && $marker !== '' && $icon !== null) {
            throw new InvalidArgumentException(sprintf('Timeline event "%s": a marker or an icon, not both.', $title));
        }
        if ($key !== null && trim($key) === '') {
            throw new InvalidArgumentException(sprintf('Timeline event "%s": an empty key.', $title));
        }
        $this->icon = Icon::from($icon);
        $this->url = $url === null ? null : Url::safe($url);
    }

    /**
     * The same event, as the current step or not.
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public function withCurrent(bool $current): self
    {
        return new self(
            $this->title,
            $this->time,
            $this->content,
            $this->color,
            $this->marker,
            $this->icon,
            $this->url,
            $current,
            $this->key,
        );
    }

    /**
     * The event as a live timeline reads it. Dates are written in $dateFormat (the
     * timeline's, "M j, Y" by default); text content stays text, HTML content is "html".
     *
     * @return array<string, string|bool>
     */
    public function toArray(string $dateFormat = Timeline::DATE_FORMAT): array
    {
        $data = ['title' => $this->title];
        if ($this->key !== null) {
            $data['key'] = $this->key;
        }
        if ($this->time instanceof DateTimeInterface) {
            $data['time'] = $this->time->format($dateFormat);
            $data['datetime'] = $this->time->format(DateTimeInterface::ATOM);
        } elseif ($this->time !== null && $this->time !== '') {
            $data['time'] = $this->time;
        }
        if ($this->content instanceof Stringable) {
            $data['html'] = (string) $this->content;
        } elseif ($this->content !== null) {
            $data['content'] = $this->content;
        }
        if ($this->color !== null) {
            $data['color'] = $this->color;
        }
        if ($this->marker !== null && $this->marker !== '') {
            $data['marker'] = $this->marker;
        }
        if ($this->icon !== null) {
            $data['icon'] = Icon::html($this->icon);
        }
        if ($this->url !== null) {
            $data['url'] = $this->url;
        }
        if ($this->current) {
            $data['current'] = true;
        }

        return $data;
    }

    /**
     * @return array<string, string|bool>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * One Server-Sent Event of Timeline::stream(): "data: {...}" and a blank line.
     */
    public function toEvent(string $dateFormat = Timeline::DATE_FORMAT): string
    {
        return 'data: ' . json_encode(
            $this->toArray($dateFormat),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ) . "\n\n";
    }

    /**
     * The marker's HTML: an icon, a text, or an empty dot.
     *
     * @internal Used by Caelrik itself: it can change in any release.
     */
    public function markerHtml(): string
    {
        $text = $this->marker !== null && $this->marker !== '';

        return Html::tag('span', [
            'class' => Html::classes([
                'caelrik-timeline-marker',
                $this->color !== null ? 'caelrik-timeline-marker-' . $this->color : null,
                $text ? 'has-text' : null,
                $this->icon !== null ? 'has-icon' : null,
            ]),
            'aria-hidden' => 'true',
        ], $this->icon !== null ? Icon::html($this->icon) : Html::escape($this->marker ?? ''));
    }
}
