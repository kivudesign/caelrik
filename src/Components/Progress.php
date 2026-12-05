<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use LogicException;

/**
 * Progress: a bar (a native <progress>, sized without inline styles) or a circle (an SVG
 * progressbar), named by its label, its value shown or not. Without a value it is
 * indeterminate: something is going on, how much is not known.
 *
 * It follows an operation on the server as it runs: url() asks an endpoint every refresh()
 * seconds, stream() listens to Server-Sent Events. Each answer is JSON:
 * `{"value": 40, "max": 120, "status": "Page 40 of 120", "state": "running"}`, every key
 * optional; "done" or "failed" ends it. The status line under it says what is going on, to
 * screen readers too. A script moves it with Caelrik.updateProgress(id, {value: 40}), or
 * follows an operation it started with Caelrik.trackProgress(id, url).
 *
 *     Progress::make()->label('Uploading report.pdf')->value(40)->showValue();
 *     Progress::make()->label('Profile complete')->value(3)->max(4)->circle()->color('success');
 *     Progress::make('export')->label('Exporting')->value(0)->url('/jobs/42')->status('Waiting');
 */
final class Progress extends Component
{
    private const LABELS = [
        'done' => 'Done',
        'failed' => 'Failed',
        'lost' => 'The progress could not be loaded.',
    ];

    private string $label = '';
    private bool $showLabel = true;
    private ?float $value = null;
    private float $max = 100;
    private bool $showValue = false;
    private bool $circle = false;
    private string $color = 'primary';
    private string $size = 'md';
    private ?string $url = null;
    private ?float $refresh = null;
    private ?string $stream = null;
    private ?string $status = null;
    /** @var array<string, string> */
    private array $labels = self::LABELS;

    public static function name(): string
    {
        return 'progress';
    }

    public function label(string $label, bool $visible = true): self
    {
        $this->label = $label;
        $this->showLabel = $visible;

        return $this;
    }

    /**
     * The value, from 0 to max; null for an indeterminate progress.
     */
    public function value(int|float|null $value): self
    {
        $this->value = $value === null ? null : (float) $value;

        return $this;
    }

    public function max(int|float $max): self
    {
        if ($max <= 0) {
            throw new InvalidArgumentException('A progress maximum is above 0.');
        }
        $this->max = (float) $max;

        return $this;
    }

    /**
     * Shows the percentage.
     */
    public function showValue(bool $show = true): self
    {
        $this->showValue = $show;

        return $this;
    }

    public function circle(bool $circle = true): self
    {
        $this->circle = $circle;

        return $this;
    }

    public function color(string $color): self
    {
        if (!in_array($color, ['primary', 'secondary', 'success', 'danger', 'warning', 'info'], true)) {
            throw new InvalidArgumentException(sprintf('Unknown progress color "%s".', $color));
        }
        $this->color = $color;

        return $this;
    }

    /**
     * sm, md or lg: the bar's thickness, the circle's diameter.
     */
    public function size(string $size): self
    {
        if (!in_array($size, ['sm', 'md', 'lg'], true)) {
            throw new InvalidArgumentException('A progress is sm, md or lg.');
        }
        $this->size = $size;

        return $this;
    }

    /**
     * Follows an operation: this endpoint answers its progress as JSON, asked again every
     * refresh() seconds until its state is "done" or "failed".
     */
    public function url(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * How often url() is asked, from 0.25 to 60 seconds (1 by default).
     */
    public function refresh(int|float $seconds): self
    {
        if ($seconds < 0.25 || $seconds > 60) {
            throw new InvalidArgumentException('A progress asks its URL every 0.25 to 60 seconds.');
        }
        $this->refresh = (float) $seconds;

        return $this;
    }

    /**
     * Follows an operation through Server-Sent Events: each message's data is the same JSON as
     * url()'s answer. The connection is closed once the state is "done" or "failed".
     */
    public function stream(string $url): self
    {
        $this->stream = $url;

        return $this;
    }

    /**
     * The status line under the progress: what is going on ("Page 4 of 12"). It is a status
     * region: screen readers say each new status, not each new value.
     */
    public function status(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    /**
     * The status texts that are not the server's: done, failed (when the answer has no status)
     * and lost (when the endpoint does not answer).
     *
     * @param array<string, string> $labels
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!isset(self::LABELS[$key])) {
                throw new InvalidArgumentException(sprintf('Unknown progress label "%s".', $key));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'max' => $this->max,
            'url' => $this->url,
            'refresh' => $this->url === null ? null : $this->refresh ?? 1.0,
            'stream' => $this->stream,
            'labels' => $this->labels === self::LABELS ? null : $this->labels,
        ], static fn (mixed $value): bool => $value !== null);
    }

    public function render(): string
    {
        if (trim($this->label) === '') {
            throw new LogicException('A progress needs a label: what is progressing.');
        }
        if ($this->url !== null && $this->stream !== null) {
            throw new LogicException(sprintf('Progress "%s": url() or stream(), not both.', $this->id));
        }
        if ($this->refresh !== null && $this->url === null) {
            throw new LogicException(sprintf('Progress "%s": refresh() needs url().', $this->id));
        }
        $id = $this->id;
        $value = $this->value === null ? null : max(0.0, min($this->max, $this->value));
        $percent = $value === null ? null : (int) round($value / $this->max * 100);

        return $this->circle
            ? $this->renderCircle($id, $value, $percent)
            : $this->renderBar($id, $value, $percent);
    }

    private function renderBar(string $id, ?float $value, ?int $percent): string
    {
        $label = $this->showLabel
            ? $this->labelTag($id)
            : '';
        $shown = $this->shownValue($percent);
        $status = $this->statusTag($id);
        $bar = Html::tag('progress', [
            'class' => 'caelrik-progress-bar',
            'id' => $id . '-bar',
            'max' => self::number($this->max),
            'value' => $value === null ? null : self::number($value),
            'aria-labelledby' => $this->showLabel ? $id . '-label' : null,
            'aria-label' => $this->showLabel ? null : $this->label,
            'aria-describedby' => $status === '' ? null : $id . '-status',
        ], $percent === null ? '' : $percent . '%');

        return Html::tag('div', array_merge($this->attributes, [
            'class' => Html::classes([
                'caelrik-progress',
                'caelrik-progress-' . $this->color,
                'caelrik-progress-' . $this->size,
                ...$this->classes,
            ]),
            'id' => $id,
        ], $this->dataAttributes()), ($label . $shown === ''
            ? ''
            : Html::tag('div', ['class' => 'caelrik-progress-text'], $label . $shown))
            . $bar . $status);
    }

    private function renderCircle(string $id, ?float $value, ?int $percent): string
    {
        // A radius of 15.9155 makes the circumference 100: the arc's length is the percentage.
        $circle = static fn (string $class, array $more = []): string => Html::tag('circle', array_merge([
            'class' => $class,
            'cx' => '18',
            'cy' => '18',
            'r' => '15.9155',
            'fill' => 'none',
        ], $more), '');
        $svg = Html::tag(
            'svg',
            ['viewBox' => '0 0 36 36', 'aria-hidden' => 'true', 'focusable' => 'false'],
            $circle('caelrik-progress-track')
                . $circle('caelrik-progress-arc', [
                    'stroke-dasharray' => ($percent ?? 25) . ' 100',
                    'transform' => 'rotate(-90 18 18)',
                ]),
        );
        $shown = $this->shownValue($percent);
        $label = $this->showLabel
            ? $this->labelTag($id)
            : '';
        $status = $this->statusTag($id);

        return Html::tag('div', array_merge($this->attributes, [
            'class' => Html::classes([
                'caelrik-progress-circle',
                'caelrik-progress-' . $this->color,
                'caelrik-progress-' . $this->size,
                $value === null ? 'is-indeterminate' : null,
                ...$this->classes,
            ]),
            'id' => $id,
        ], $this->dataAttributes()), Html::tag('div', [
            'class' => 'caelrik-progress-dial',
            'role' => 'progressbar',
            'aria-valuemin' => $value === null ? null : '0',
            'aria-valuemax' => $value === null ? null : self::number($this->max),
            'aria-valuenow' => $value === null ? null : self::number($value),
            'aria-valuetext' => $percent === null ? null : $percent . '%',
            'aria-labelledby' => $this->showLabel ? $id . '-label' : null,
            'aria-label' => $this->showLabel ? null : $this->label,
            'aria-describedby' => $status === '' ? null : $id . '-status',
        ], $svg . $shown) . $label . $status);
    }

    /**
     * The percentage shown; empty while indeterminate, for the script to fill.
     */
    private function shownValue(?int $percent): string
    {
        return $this->showValue
            ? Html::tag('span', ['class' => 'caelrik-progress-value', 'aria-hidden' => 'true'], $percent === null
                ? ''
                : $percent . '%')
            : '';
    }

    /**
     * The status region, there from the start when the progress follows an operation, so that
     * screen readers say its changes.
     */
    private function statusTag(string $id): string
    {
        if ($this->status === null && $this->url === null && $this->stream === null) {
            return '';
        }

        return Html::tag(
            'div',
            ['class' => 'caelrik-progress-status', 'id' => $id . '-status', 'role' => 'status'],
            Html::escape($this->status ?? ''),
        );
    }

    /**
     * @return array<string, string>
     */
    private function dataAttributes(): array
    {
        return [
            'data-caelrik' => self::name(),
            'data-caelrik-options' => json_encode(
                $this->toArray(),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
            ),
        ];
    }

    private function labelTag(string $id): string
    {
        return Html::tag(
            'span',
            ['class' => 'caelrik-progress-label', 'id' => $id . '-label'],
            Html::escape($this->label),
        );
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
