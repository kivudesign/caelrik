<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Data\TimelineEvent;
use Caelrik\Ui\Support\Color;
use Caelrik\Ui\Support\Html;
use DateTimeInterface;
use InvalidArgumentException;
use LogicException;
use Stringable;

/**
 * A timeline: an ordered list of events, each with a title, a time (a <time> element for a
 * date), a description, a colored marker (a dot, a short text or an icon) and an optional
 * link. The current step is marked with aria-current="step" and a ring. alternate() puts
 * the events on both sides of the line, when the timeline is wide enough.
 *
 *     Timeline::make('order')->label('Order history')
 *         ->event('Order placed', new DateTimeImmutable('2026-11-01 09:30'), 'Paid by card.', color: 'success')
 *         ->event('Shipped', 'Yesterday', icon: 'truck', current: true);
 *
 * It is plain HTML. A live timeline follows what happens on the server: it asks its url()
 * every few seconds, or listens to its stream(), and adds the new events (TimelineEvent) as
 * they come; screen readers say them.
 */
final class Timeline extends Component
{
    public const COLORS = Color::NAMES;
    public const DATE_FORMAT = 'M j, Y';
    public const LABELS = [
        'added' => 'New: {title}',
        'addedMany' => '{count} new events',
        'current' => 'Now: {title}',
        'lost' => 'The timeline could not be updated.',
        'retry' => 'Try again',
    ];

    private ?string $label = null;
    private ?int $headingLevel = null;
    private string $dateFormat = self::DATE_FORMAT;
    private bool $alternate = false;
    private ?string $url = null;
    private ?float $refresh = null;
    private ?string $stream = null;
    private bool $newestFirst = false;
    private ?int $limit = null;

    /** @var array<string, string> */
    private array $labels = self::LABELS;

    /** @var list<TimelineEvent> */
    private array $events = [];

    public static function name(): string
    {
        return 'timeline';
    }

    /**
     * Names the list for screen readers ("Order history": they say "Order history, list, 4
     * items").
     *
     * @param string $label The list's name.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Makes the events' titles headings, so screen reader users move from one event to the next
     * with their heading keys. They are paragraphs by default.
     *
     * @param int|null $level 2 to 6: one below the heading above the timeline; null for paragraphs.
     * @throws InvalidArgumentException When $level is outside 2 to 6.
     */
    public function headingLevel(?int $level): self
    {
        if ($level !== null && ($level < 2 || $level > 6)) {
            throw new InvalidArgumentException('A timeline heading is h2 to h6.');
        }
        $this->headingLevel = $level;

        return $this;
    }

    /**
     * How the events' dates are written.
     *
     * @param string $format PHP's date() letters: "M j, Y" (Nov 5, 2026) by default; "j F Y H:i"
     *     for a time too.
     */
    public function dateFormat(string $format): self
    {
        $this->dateFormat = $format;

        return $this;
    }

    /**
     * Puts the events on both sides of the line, one on the right, the next on the left, when the
     * timeline is 36rem (576px) wide or more; on one side when it is narrower (on a phone, in a
     * narrow column or card). Its own width decides, not the screen's.
     *
     * @param bool $alternate True for both sides; false (the default) for one.
     */
    public function alternate(bool $alternate = true): self
    {
        $this->alternate = $alternate;

        return $this;
    }

    /**
     * Adds an event, after the ones before (or before them with newestFirst()).
     *
     * @param string $title The event's name.
     * @param DateTimeInterface|string|null $time When: a date, written with dateFormat() inside a
     *     <time datetime> element; or a text written as it is ("Yesterday"); null for none.
     * @param string|Stringable|null $content A text under the title, or HTML from a component or
     *     Html::raw().
     * @param string|null $color The marker's color: primary, secondary, success, danger, warning,
     *     info or dark; null for the page's.
     * @param string|null $marker A short text in the marker ("✓", "3"), decorative.
     * @param string|null $url Makes the title a link: a relative, http or https URL.
     * @param bool $current True: the current step, marked and said ("Current step"). Only one event
     *     is current: the last one marked.
     * @param string|Stringable|null $icon An icon in the marker: a Bootstrap icon's name ('truck'),
     *     an Icon, or HTML you trust. A marker has a text or an icon, not both.
     * @param string|null $key Names the event, so a live timeline updates it in place.
     * @throws InvalidArgumentException When $title is empty, $color is unknown, both $marker and $icon
     *     are given, or $key is empty.
     */
    public function event(
        string $title,
        DateTimeInterface|string|null $time = null,
        string|Stringable|null $content = null,
        ?string $color = null,
        ?string $marker = null,
        ?string $url = null,
        bool $current = false,
        string|Stringable|null $icon = null,
        ?string $key = null,
    ): self {
        return $this->add(new TimelineEvent($title, $time, $content, $color, $marker, $icon, $url, $current, $key));
    }

    /**
     * Adds events made beforehand (TimelineEvent), in order: events built from your data in a
     * loop or a function, such as the one a live timeline's url() answers with, so the page and
     * its endpoint show the same events. Only one event is current: the last one marked.
     *
     *     Timeline::make('order')->label('Order history')->add(...orderEvents($order));
     *
     * @param TimelineEvent ...$events The events, in order.
     */
    public function add(TimelineEvent ...$events): self
    {
        foreach ($events as $event) {
            if ($event->current) {
                $this->events = array_map(
                    static fn (TimelineEvent $shown): TimelineEvent => $shown->withCurrent(false),
                    $this->events,
                );
            }
            $this->events[] = $event;
        }

        return $this;
    }

    /**
     * Follows what happens on the server: the timeline asks this URL every refresh() seconds (5
     * by default). It answers {"events": [...]} (answer() builds it), with all the events or only the
     * new ones: an event whose key is shown is updated, a new one is added. {"current": "key"} moves
     * the current step, {"done": true} stops asking. Not with stream().
     *
     * @param string $url The endpoint's URL, asked with GET.
     */
    public function url(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * How often url() is asked. render() throws a LogicException without url().
     *
     * @param int|float $seconds 1 to 300; 5 by default.
     * @throws InvalidArgumentException When $seconds is outside 1 to 300.
     */
    public function refresh(int|float $seconds): self
    {
        if ($seconds < 1 || $seconds > 300) {
            throw new InvalidArgumentException('A timeline asks its URL every 1 to 300 seconds.');
        }
        $this->refresh = (float) $seconds;

        return $this;
    }

    /**
     * Follows Server-Sent Events: each message's data is an event (TimelineEvent::toEvent()), or
     * the same JSON as url()'s answer. Not with url().
     *
     * @param string $url The event stream's URL.
     */
    public function stream(string $url): self
    {
        $this->stream = $url;

        return $this;
    }

    /**
     * Shows the newest event first, as an activity feed does: a live timeline adds its new
     * events at the top.
     *
     * @param bool $newestFirst True for the newest first; false (the default) for the oldest.
     */
    public function newestFirst(bool $newestFirst = true): self
    {
        $this->newestFirst = $newestFirst;

        return $this;
    }

    /**
     * Keeps at most this many events: as new ones come, the oldest go.
     *
     * @param int|null $limit 1 or more; null (the default) keeps them all.
     * @throws InvalidArgumentException When $limit is below 1.
     */
    public function limit(?int $limit): self
    {
        if ($limit !== null && $limit < 1) {
            throw new InvalidArgumentException('A timeline keeps at least one event.');
        }
        $this->limit = $limit;

        return $this;
    }

    /**
     * Translates a live timeline's texts: what screen readers say of new events ('added' with
     * {title}, 'addedMany' with {count}, 'current' with {title}), and the notice when the server does
     * not answer ('lost', 'retry').
     *
     * @param array<string, string> $labels Text by key.
     * @throws InvalidArgumentException When a key is unknown.
     */
    public function labels(array $labels): self
    {
        $unknown = array_diff_key($labels, self::LABELS);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(
                'Unknown timeline label "%s": use %s.',
                array_key_first($unknown),
                implode(', ', array_keys(self::LABELS)),
            ));
        }
        $this->labels = array_merge($this->labels, $labels);

        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'url' => $this->url,
            'refresh' => $this->url === null ? null : $this->refresh ?? 5.0,
            'stream' => $this->stream,
            'newestFirst' => $this->newestFirst ?: null,
            'limit' => $this->limit,
            'headingLevel' => $this->headingLevel,
            'labels' => $this->labels === self::LABELS ? null : $this->labels,
        ], static fn (mixed $value): bool => $value !== null);
    }

    public function render(): string
    {
        if ($this->url !== null && $this->stream !== null) {
            throw new LogicException(sprintf('Timeline "%s": url() or stream(), not both.', $this->id));
        }
        if ($this->refresh !== null && $this->url === null) {
            throw new LogicException(sprintf('Timeline "%s": refresh() needs url().', $this->id));
        }
        // A live timeline may start empty: its events come from the server.
        if ($this->events === [] && $this->url === null && $this->stream === null) {
            throw new LogicException(sprintf('Timeline "%s" has no event.', $this->id));
        }
        $events = $this->newestFirst ? array_reverse($this->events) : $this->events;
        if ($this->limit !== null) {
            $events = $this->newestFirst
                ? array_slice($events, 0, $this->limit)
                : array_slice($events, -$this->limit);
        }
        $items = '';
        foreach ($events as $event) {
            $items .= $this->renderEvent($event);
        }
        $attributes = $this->rootAttributes([
            'caelrik-timeline',
            $this->alternate ? 'caelrik-timeline-alternate' : null,
        ]);
        $attributes['aria-label'] = $this->label;

        return Html::tag('ol', $attributes, $items);
    }

    /**
     * The JSON url()'s endpoint answers, with this timeline's date format: {"events": [...]}, and
     * {"done": true} once nothing more will come.
     *
     * @param iterable<TimelineEvent> $events The events to send: all, or only the new ones.
     * @param bool $done True when the timeline can stop asking.
     *
     * @return array{events: list<array<string, string|bool>>, done?: true}
     */
    public function answer(iterable $events, bool $done = false): array
    {
        $answer = ['events' => []];
        foreach ($events as $event) {
            $answer['events'][] = $event->toArray($this->dateFormat);
        }
        if ($done) {
            $answer['done'] = true;
        }

        return $answer;
    }

    private function renderEvent(TimelineEvent $event): string
    {
        $title = Html::escape($event->title);
        if ($event->url !== null) {
            $title = Html::tag('a', ['href' => $event->url], $title);
        }
        $body = Html::tag(
            $this->headingLevel === null ? 'p' : 'h' . $this->headingLevel,
            ['class' => 'caelrik-timeline-title'],
            $title,
        );

        $time = $event->time;
        if ($time instanceof DateTimeInterface) {
            $body .= Html::tag(
                'time',
                ['class' => 'caelrik-timeline-time', 'datetime' => $time->format(DateTimeInterface::ATOM)],
                Html::escape($time->format($this->dateFormat)),
            );
        } elseif ($time !== null && $time !== '') {
            $body .= Html::tag('p', ['class' => 'caelrik-timeline-time'], Html::escape($time));
        }
        if ($event->content !== null) {
            $body .= Html::tag('div', ['class' => 'caelrik-timeline-content'], Html::content($event->content));
        }

        return Html::tag('li', [
            'class' => Html::classes(['caelrik-timeline-event', $event->current ? 'is-current' : null]),
            'data-key' => $event->key,
            'aria-current' => $event->current ? 'step' : null,
        ], $event->markerHtml() . Html::tag('div', ['class' => 'caelrik-timeline-body'], $body));
    }
}
