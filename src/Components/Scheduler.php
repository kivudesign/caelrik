<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Data\DateRange;
use Caelrik\Ui\Data\Event;
use Caelrik\Ui\Data\EventResult;
use Caelrik\Ui\Data\EventSourceInterface;
use Caelrik\Ui\Support\Dates;
use Caelrik\Ui\Support\Html;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Scheduler / calendar backed by FullCalendar (MIT plugins only).
 *
 * Events are embedded with events() or loaded per visible range from url(); the endpoint
 * answers with respond(). With createUrl(), updateUrl() and deleteUrl() users can add,
 * move, resize and remove events; each change is POSTed as JSON with the CSRF header,
 * and rolled back in the calendar if the server rejects it.
 */
final class Scheduler extends Component
{
    /** Public view names => FullCalendar view names. */
    public const VIEWS = [
        'month' => 'dayGridMonth',
        'week' => 'timeGridWeek',
        'day' => 'timeGridDay',
        'list' => 'listWeek',
    ];

    private string $view = 'month';

    /** @var list<string> */
    private array $views = ['month', 'week', 'day', 'list'];

    private ?string $date = null;

    private ?string $url = null;

    /** @var list<Event> */
    private array $events = [];

    /** @var array{startTime: string, endTime: string, daysOfWeek: list<int>}|null */
    private ?array $businessHours = null;

    private ?int $firstDay = null;

    private ?string $locale = null;

    private string $timeZone = 'local';

    private string $title = 'Calendar';

    private ?string $slotMinTime = null;

    private ?string $slotMaxTime = null;

    private ?string $createUrl = null;

    private ?string $updateUrl = null;

    private ?string $deleteUrl = null;

    private ?string $csrfToken = null;

    private string $csrfHeader = 'X-CSRF-TOKEN';

    /** Texts of the event dialog and of the delete confirmation, with their English defaults in scheduler-config.js. */
    public const LABELS = [
        'confirmDelete', 'createEvent', 'editEvent', 'title', 'allDay', 'start', 'end',
        'save', 'cancel', 'delete', 'titleRequired', 'startRequired', 'endBeforeStart',
    ];

    /** @var array<string, string> */
    private array $labels = [];

    public static function name(): string
    {
        return 'scheduler';
    }

    /**
     * The view the calendar opens with.
     *
     * @param string $view month (the default), week, day or list (the week's events as a list).
     * @throws InvalidArgumentException When $view is unknown.
     */
    public function view(string $view): self
    {
        $this->view = self::assertView($view);

        return $this;
    }

    /**
     * The views offered in the toolbar, in order; all four by default.
     *
     * @param string ...$views month, week, day and list.
     * @throws InvalidArgumentException When a view is unknown.
     */
    public function views(string ...$views): self
    {
        $this->views = array_values(array_unique(array_map(self::assertView(...), $views)));

        return $this;
    }

    /**
     * The date the calendar opens on; today by default.
     *
     * @param DateTimeInterface|string $date A date, or a string such as "2026-11-05".
     * @throws InvalidArgumentException When the string is not a date.
     */
    public function date(DateTimeInterface|string $date): self
    {
        $this->date = Dates::parse($date)->format('Y-m-d');

        return $this;
    }

    /**
     * Loads the events of each range shown from this endpoint: a GET with ?start=…&end=… (ISO
     * 8601), answered by respond(). It is asked again when the user moves to another range.
     *
     * @param string $url The endpoint's URL.
     */
    public function url(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Events written in the page: shown in the calendar, and listed for browsers without
     * JavaScript. Use url() for many events.
     *
     * @param iterable<Event|array<string, mixed>> $events Events, or arrays as Event::fromArray()
     *     reads them: 'title' and 'start' required; 'end', 'allDay', 'id', 'color' (#hex or a color
     *     name), 'url', 'extendedProps'. A start without a time ("2026-11-12") is an all-day event.
     * @throws InvalidArgumentException When an event is invalid (no title or start, an end before
     *     its start, an unsafe color or URL).
     */
    public function events(iterable $events): self
    {
        $this->events = [];

        foreach ($events as $event) {
            $this->events[] = $event instanceof Event ? $event : Event::fromArray($event);
        }

        return $this;
    }

    /**
     * Highlights working hours in the week and day views.
     *
     * @param string $start Their start, "HH:MM": "09:00" by default.
     * @param string $end Their end, "HH:MM": "17:00" by default.
     * @param list<int> $days The working days, 0 (Sunday) to 6 (Saturday): Monday to Friday by
     *     default.
     * @throws InvalidArgumentException When a time is not HH:MM, or a day is outside 0 to 6.
     */
    public function businessHours(string $start = '09:00', string $end = '17:00', array $days = [1, 2, 3, 4, 5]): self
    {
        foreach ($days as $day) {
            if (!is_int($day) || $day < 0 || $day > 6) {
                throw new InvalidArgumentException('Business days must be integers from 0 (Sunday) to 6.');
            }
        }

        $this->businessHours = [
            'startTime' => self::assertTime($start),
            'endTime' => self::assertTime($end),
            'daysOfWeek' => array_values($days),
        ];

        return $this;
    }

    /**
     * The hours shown in the week and day views; the whole day by default.
     *
     * @param string $min The first hour, "HH:MM" ("07:00").
     * @param string $max The last, "HH:MM" ("20:00").
     * @throws InvalidArgumentException When a time is not HH:MM.
     */
    public function slotTimes(string $min, string $max): self
    {
        $this->slotMinTime = self::assertTime($min);
        $this->slotMaxTime = self::assertTime($max);

        return $this;
    }

    /**
     * The first day of the week, in the month and week views; the locale's by default.
     *
     * @param int $day 0 (Sunday) to 6 (Saturday): 1 for Monday.
     * @throws InvalidArgumentException When $day is outside 0 to 6.
     */
    public function firstDay(int $day): self
    {
        if ($day < 0 || $day > 6) {
            throw new InvalidArgumentException('First day must be from 0 (Sunday) to 6.');
        }

        $this->firstDay = $day;

        return $this;
    }

    /**
     * The language of the dates and the toolbar's texts; English by default. The event dialog's
     * texts are translated with labels().
     *
     * @param string $locale A BCP 47 code: "fr", "en-GB", "pt-BR".
     * @throws InvalidArgumentException When $locale is not one.
     */
    public function locale(string $locale): self
    {
        if (preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $locale) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid locale "%s".', $locale));
        }

        $this->locale = $locale;

        return $this;
    }

    /**
     * The time zone events are shown in.
     *
     * @param string $timeZone "local" (the browser's, the default), "UTC", or an IANA name such as
     *     "Europe/Paris".
     * @throws InvalidArgumentException When $timeZone is unknown.
     */
    public function timeZone(string $timeZone): self
    {
        $known = DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC);

        if ($timeZone !== 'local' && $timeZone !== 'UTC' && !in_array($timeZone, $known, true)) {
            throw new InvalidArgumentException(sprintf('Unknown time zone "%s".', $timeZone));
        }

        $this->timeZone = $timeZone;

        return $this;
    }

    /**
     * The calendar region's accessible name: "Calendar" by default.
     *
     * @param string $title The name ("Team calendar").
     */
    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Lets users create events: clicking a day or a time, selecting several, or the toolbar's New
     * event button opens the event dialog. The new event is POSTed to this URL as JSON, {"title",
     * "start", "end", "allDay"}: save it and answer {"data": event} with its id, or an error status
     * (it is then removed).
     *
     * @param string $url The endpoint's URL.
     */
    public function createUrl(string $url): self
    {
        $this->createUrl = $url;

        return $this;
    }

    /**
     * Lets users move and resize events, by dragging or in the event dialog (Enter, Space or a
     * click on an event), so dates can be changed without a mouse. Each change is POSTed to this URL
     * as JSON, {"id", "title", "start", "end", "allDay"}: answer {"data": event}, or an error status
     * (the change is then rolled back).
     *
     * @param string $url The endpoint's URL.
     */
    public function updateUrl(string $url): self
    {
        $this->updateUrl = $url;

        return $this;
    }

    /**
     * Lets users delete events, after a confirmation: from the event dialog's Delete button with
     * updateUrl(), or else by clicking (or Enter on) an event without a URL. The event is POSTed to
     * this URL as JSON, {"id", "title", "start", "end", "allDay"}: answer a 2xx, or an error status
     * (it then stays).
     *
     * @param string $url The endpoint's URL.
     */
    public function deleteUrl(string $url): self
    {
        $this->deleteUrl = $url;

        return $this;
    }

    /**
     * Sends a CSRF token in a header with every change.
     *
     * @param string $token The token: csrf_token() in Laravel, the token manager's in Symfony.
     * @param string $header The header's name: 'X-CSRF-TOKEN' by default, which Laravel reads.
     * @throws InvalidArgumentException When $header is not a valid header name.
     */
    public function csrf(string $token, string $header = 'X-CSRF-TOKEN'): self
    {
        if (preg_match('/^[A-Za-z0-9-]+$/', $header) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid header name "%s".', $header));
        }

        $this->csrfToken = $token;
        $this->csrfHeader = $header;

        return $this;
    }

    /**
     * Translates the event dialog and the delete confirmation, e.g. ['save' => 'Enregistrer'].
     * "{title}" in confirmDelete and editEvent is replaced by the event title.
     *
     * @param array<string, string> $labels Keys from self::LABELS.
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!in_array($key, self::LABELS, true)) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown scheduler label "%s". Available: %s.',
                    $key,
                    implode(', ', self::LABELS),
                ));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    /**
     * Answers FullCalendar's request for the visible range (`?start=...&end=...`).
     *
     * @param array<string, mixed> $query Usually `$_GET` or `$request->query()`.
     * @throws InvalidArgumentException When the range is missing, invalid or too long: answer with HTTP 400.
     */
    public function respond(EventSourceInterface $source, array $query): EventResult
    {
        $range = DateRange::fromQuery($query);
        $events = [];

        foreach ($source->between($range) as $event) {
            if ($range->overlaps($event)) {
                $events[] = $event;
            }
        }

        return new EventResult($events, $range);
    }

    public function toArray(): array
    {
        return array_filter([
            'view' => self::VIEWS[$this->view],
            'views' => array_map(static fn (string $view): string => self::VIEWS[$view], $this->views),
            'date' => $this->date,
            'url' => $this->url,
            'events' => $this->url === null
                ? array_map(static fn (Event $event): array => $event->toArray(), $this->events)
                : null,
            'businessHours' => $this->businessHours,
            'slotMinTime' => $this->slotMinTime,
            'slotMaxTime' => $this->slotMaxTime,
            'firstDay' => $this->firstDay,
            'locale' => $this->locale,
            'timeZone' => $this->timeZone,
            'createUrl' => $this->createUrl,
            'updateUrl' => $this->updateUrl,
            'deleteUrl' => $this->deleteUrl,
            'csrf' => $this->csrfToken === null ? null : ['header' => $this->csrfHeader, 'token' => $this->csrfToken],
            'labels' => $this->labels,
            'options' => $this->options,
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    public function render(): string
    {
        $attributes = array_merge($this->rootAttributes(['caelrik-scheduler']), [
            'role' => 'region',
            'aria-label' => $this->title,
        ]);

        return Html::tag('div', $attributes, $this->fallback());
    }

    /**
     * Content shown until (or unless) JavaScript replaces it with the calendar.
     */
    private function fallback(): string
    {
        if ($this->url !== null) {
            return Html::tag('noscript', [], Html::tag('p', [], 'JavaScript is required to display this calendar.'));
        }

        if ($this->events === []) {
            return Html::tag('p', ['class' => 'caelrik-scheduler__fallback'], 'No events.');
        }

        $items = '';
        foreach ($this->events as $event) {
            $format = $event->allDay ? 'Y-m-d' : 'Y-m-d H:i';
            $when = $event->start->format($format)
                . ($event->end === null ? '' : ' – ' . $event->end->format($format));
            $datetime = $event->start->format($event->allDay ? 'Y-m-d' : DATE_ATOM);

            $items .= Html::tag(
                'li',
                [],
                Html::tag('time', ['datetime' => $datetime], Html::escape($when)) . ' ' . Html::escape($event->title),
            );
        }

        return Html::tag('ul', ['class' => 'caelrik-scheduler__fallback'], $items);
    }

    private static function assertView(string $view): string
    {
        if (!isset(self::VIEWS[$view])) {
            throw new InvalidArgumentException(sprintf(
                'Unknown view "%s". Supported: %s.',
                $view,
                implode(', ', array_keys(self::VIEWS)),
            ));
        }

        return $view;
    }

    private static function assertTime(string $time): string
    {
        if (preg_match('/^([01]\d|2[0-4]):[0-5]\d$/', $time) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid time "%s": expected HH:MM.', $time));
        }

        return $time;
    }
}
