<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Data\TimelineEvent;
use Caelrik\Ui\Support\Html;
use DateTimeInterface;
use InvalidArgumentException;
use LogicException;
use Stringable;

/**
 * A timeline: an ordered list of events, each with a title, a time (a <time> element for a
 * date), a description, a colored marker (a dot, a short text or an icon) and an optional
 * link. The current step is marked with aria-current="step" and a ring. On wide screens,
 * alternate() puts the events on both sides of the line.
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
    public const COLORS = ['primary', 'secondary', 'success', 'danger', 'warning', 'info'];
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
     * Names the list for screen readers ("Order history, list, 4 items").
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Event titles as headings (h2 to h6), to move from one event to the next; paragraphs by default.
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
     * The format of dates (PHP's date() letters), "M j, Y" by default.
     */
    public function dateFormat(string $format): self
    {
        $this->dateFormat = $format;

        return $this;
    }

    /**
     * Events on both sides of the line on wide screens (one side on phones).
     */
    public function alternate(bool $alternate = true): self
    {
        $this->alternate = $alternate;

        return $this;
    }

    /**
     * Adds an event. A date is shown in the date format inside a <time> element; a string
     * ("Yesterday") is shown as it is. The marker is a short decorative text ("✓", "3"), or an
     * icon: a Bootstrap icon's name ('truck'), an Icon, or trusted HTML. The key names the
     * event for a live timeline, which updates it in place.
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
     * Adds events made beforehand (TimelineEvent), e.g. the same ones a live timeline's
     * url() answers. Only one event is current: the last one marked.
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
     * Follows what happens on the server: the timeline asks this URL every refresh() seconds.
     * Its answer is {"events": [...]} (TimelineEvent), with all the events or only the new ones:
     * an event whose key is shown is updated, a new one is added. {"current": "key"} moves the
     * current step, {"done": true} stops asking.
     */
    public function url(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * How often url() is asked, from 1 to 300 seconds (5 by default).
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
     * the same JSON as url()'s answer.
     */
    public function stream(string $url): self
    {
        $this->stream = $url;

        return $this;
    }

    /**
     * The newest event first: new events are added at the top (an activity feed).
     */
    public function newestFirst(bool $newestFirst = true): self
    {
        $this->newestFirst = $newestFirst;

        return $this;
    }

    /**
     * Keeps at most this many events: as new ones come, the oldest go.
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
     * The texts of a live timeline: what screen readers say of new events (added, addedMany,
     * current, with {title} and {count}), and the notice when the server does not answer
     * (lost, retry).
     *
     * @param array<string, string> $labels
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
     * The JSON of url()'s answer, with this timeline's date format: {"events": [...]}, and
     * {"done": true} once nothing more will come.
     *
     * @param iterable<TimelineEvent> $events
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
