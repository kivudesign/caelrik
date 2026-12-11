<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Arr;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use InvalidArgumentException;
use LogicException;

/**
 * Chart backed by Apache ECharts.
 *
 * Data is either embedded (labels() + dataset(), or fromRows()) or loaded from an
 * endpoint with url(); the endpoint returns `{"data": $chart->toData()}`. With refresh(),
 * it is loaded again every few seconds; Caelrik.updateChart() gives it new data from the
 * page's own script. The type gauge is ECharts' gauge: a value on a dial.
 * A visually hidden data table is rendered as the text alternative (WCAG 1.1.1).
 * Colors follow Bootstrap and the color mode, or an ECharts theme (theme()).
 */
final class Chart extends Component
{
    public const TYPES = ['line', 'bar', 'pie', 'doughnut', 'radar', 'polarArea', 'scatter', 'bubble', 'gauge'];

    public const RENDERERS = ['svg', 'canvas'];

    /** How periods() are shown: a group of buttons, or a dropdown. */
    public const PERIOD_DISPLAYS = ['buttons', 'dropdown'];

    /** The chart's own texts, which texts() translates: labels() are the data's categories. */
    public const TEXTS = [
        'loadFailed' => 'The chart could not be loaded.',
        'retry' => 'Try again',
    ];

    /** The themes ECharts ships (node_modules/echarts/theme), bundled one chunk each. */
    private const BUILT_IN_THEMES = [
        'azul', 'bee-inspired', 'blue', 'caravan', 'carp', 'cool', 'dark', 'dark-blue', 'dark-bold',
        'dark-digerati', 'dark-fresh-cut', 'dark-mushroom', 'eduardo', 'forest', 'fresh-cut', 'fruit', 'gray',
        'green', 'helianthus', 'infographic', 'inspired', 'jazz', 'london', 'macarons', 'macarons2', 'mint',
        'rainbow', 'red', 'red-velvet', 'roma', 'royal', 'sakura', 'shine', 'tech-blue', 'v5', 'vintage',
    ];

    private string $type = 'line';

    /** @var list<string|int|float> */
    private array $labels = [];

    /** @var list<array<string, mixed>> */
    private array $datasets = [];

    private ?string $url = null;

    /** @var array<string, string> */
    private array $texts = self::TEXTS;

    private ?int $refresh = null;

    private string $title = 'Chart';

    private bool $showTitle = false;

    private ?int $height = null;

    private ?bool $patterns = null;

    /** @var string|array<string, mixed>|null */
    private string|array|null $theme = null;

    /** @var string|array<string, mixed>|null */
    private string|array|null $darkTheme = null;

    private string $renderer = 'svg';

    /** @var array<string, string> key => label */
    private array $periods = [];
    private ?string $periodDefault = null;
    private ?string $period = null;
    private string $periodName = 'period';
    private string $periodLabel = 'Period';
    private string $periodDisplay = 'buttons';

    /** @var array<string, mixed> the request's query, kept in the periods' links */
    private array $query = [];

    /** @var list<Action> */
    private array $actions = [];
    private bool $ajax = false;

    public static function name(): string
    {
        return 'chart';
    }

    /**
     * The chart's type: which values its datasets hold (see the Chart page, "The values each chart
     * type takes").
     *
     * @param string $type line (the default), bar, pie, doughnut, radar, polarArea (equal angles,
     *     the radius shows the value), scatter (points [x, y]), bubble (points [x, y, r]) or gauge
     *     (a dial per dataset).
     * @throws InvalidArgumentException When $type is unknown.
     */
    public function type(string $type): self
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported chart type "%s". Supported: %s.',
                $type,
                implode(', ', self::TYPES),
            ));
        }

        $this->type = $type;

        return $this;
    }

    /**
     * The labels: the categories along the x axis, the slices of a pie, the axes of a radar, or
     * the names of points and dials. A dataset has one value per label, in the same order.
     *
     * @param list<string|int|float> $labels The labels.
     */
    public function labels(array $labels): self
    {
        $this->labels = array_values($labels);

        return $this;
    }

    /**
     * Adds a series to the chart: one line, one color of bars, one ring of a pie. Its name is in
     * the legend, the tooltip and the data table.
     *
     * @param string $label The series' name.
     * @param list<int|float|null|array<string, int|float>> $data Its values, one per label: numbers,
     *     null for a gap; points [x, y] or ['x' => …, 'y' => …] on a scatter chart, [x, y, r] on a
     *     bubble chart.
     * @param array<string, mixed> $options ECharts series options for this series (smooth,
     *     areaStyle, stack, color, markLine…), as a PHP array: merged into the series it becomes,
     *     over Caelrik's.
     */
    public function dataset(string $label, array $data, array $options = []): self
    {
        // ECharts' `label` (the values written on the chart) would take the place of the
        // dataset's name: it goes under `series`, which chart-config.js merges into the series.
        if (array_key_exists('label', $options)) {
            $options['series'] = ['label' => $options['label']] + (array) ($options['series'] ?? []);
            unset($options['label']);
        }
        unset($options['data']);
        $this->datasets[] = ['label' => $label, 'data' => array_values($data)] + $options;

        return $this;
    }

    /**
     * Labels and datasets from rows, such as a database result: one label per row, one dataset
     * per field of $series. Numeric strings become numbers; other values, or a missing field, null.
     * It replaces the labels and datasets given before.
     *
     * @param iterable<array<string, mixed>> $rows The rows, as arrays: an array, a generator, an
     *     Eloquent collection's toArray(), a Doctrine getArrayResult().
     * @param string $labelField The field giving each row's label ('month'); 'a.b' reads a nested
     *     field.
     * @param array<string, string> $series Field => dataset name: ['revenue' => 'Revenue'].
     */
    public function fromRows(iterable $rows, string $labelField, array $series): self
    {
        $labels = [];
        $values = array_fill_keys(array_keys($series), []);

        foreach ($rows as $row) {
            $labels[] = Arr::toText(Arr::get($row, $labelField));

            foreach (array_keys($series) as $field) {
                $value = Arr::get($row, $field);
                $values[$field][] = is_numeric($value) ? $value + 0 : null;
            }
        }

        $this->labels = $labels;
        $this->datasets = [];

        foreach ($series as $field => $label) {
            $this->dataset($label, $values[$field]);
        }

        return $this;
    }

    /**
     * Loads the labels and datasets from an endpoint when the page opens (a GET, with the page's
     * cookies). It answers JSON: {"data": {"labels": [...], "datasets": [{"label": ..., "data":
     * [...]}]}}, built with toData(). The type, title, height and options() stay the page's; the
     * datasets given here are drawn until it answers, and their options are kept.
     *
     * @param string $url The endpoint's URL.
     */
    public function url(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Translates the chart's own texts: Chart::TEXTS lists every key with its English text.
     * When url() fails, the chart says loadFailed above its drawing, with a retry button that
     * asks again; the console says why.
     *
     * @param array<string, string> $texts Text by key.
     * @throws InvalidArgumentException When a key is unknown.
     */
    public function texts(array $texts): self
    {
        foreach ($texts as $key => $text) {
            if (!array_key_exists($key, self::TEXTS)) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown chart text "%s": use %s.',
                    $key,
                    implode(', ', array_keys(self::TEXTS)),
                ));
            }
            $this->texts[$key] = $text;
        }

        return $this;
    }

    /**
     * Loads the data again from url() every $seconds, not while the page is hidden, for live
     * figures: the chart moves to the new values and its data table follows. A dataset's own options
     * (dataset()'s third argument: a gauge's min, max, format…) are kept. render() throws a
     * LogicException without url().
     *
     * @param int $seconds 1 or more.
     * @throws InvalidArgumentException When $seconds is below 1.
     */
    public function refresh(int $seconds): self
    {
        if ($seconds < 1) {
            throw new InvalidArgumentException('A chart refreshes every second at most.');
        }
        $this->refresh = $seconds;

        return $this;
    }

    /**
     * The chart's accessible name: the drawing is an image (role="img") named by it, and it is
     * the data table's caption. Always set one.
     *
     * @param string $title The name.
     * @param bool $visible True (the default): also shown above the chart. False: for screen
     *     readers only, when a heading above already says it.
     */
    public function title(string $title, bool $visible = true): self
    {
        $this->title = $title;
        $this->showTitle = $visible;

        return $this;
    }

    /**
     * Choices of period above the chart, top right ("Today", "This week", "This month"…): a group
     * of links, the chosen one marked (aria-current). Each link adds `?period=key` to the page's
     * address, so without JavaScript the page opens again with that period, and period() reads it
     * to build the data. With url(), the chart loads its data again with the period, in place;
     * with ajax(), the chart is updated in place from the page itself.
     *
     * @param array<string, string> $periods Key => label, in order: ['today' => 'Today', 'month'
     *     => 'This month']. A key is letters, digits, - and _.
     * @param string|null $default The key chosen when the request has none; the first by default.
     * @param string $name The query parameter: 'period' by default.
     * @param string $label The group's accessible name: 'Period' by default.
     * @param string $display buttons (the default: a group of buttons, for a few short choices)
     *     or dropdown (a button showing the chosen period, which opens a list of the others: for
     *     many choices or a narrow chart). Both are links, and work without JavaScript.
     * @throws InvalidArgumentException When there is no period, a key or $name is invalid,
     *     $default is not a key, or $display is unknown.
     */
    public function periods(
        array $periods,
        ?string $default = null,
        string $name = 'period',
        string $label = 'Period',
        string $display = 'buttons',
    ): self {
        if (!in_array($display, self::PERIOD_DISPLAYS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown period display "%s": use %s.',
                $display,
                implode(' or ', self::PERIOD_DISPLAYS),
            ));
        }
        if ($periods === []) {
            throw new InvalidArgumentException('A chart needs one period at least.');
        }
        foreach (array_keys($periods) as $key) {
            if (preg_match('/^[A-Za-z0-9_-]+$/', (string) $key) !== 1) {
                throw new InvalidArgumentException(sprintf('Invalid period "%s": letters, digits, - and _.', $key));
            }
        }
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid period parameter "%s".', $name));
        }
        $periods = array_combine(array_map('strval', array_keys($periods)), array_values($periods));
        if ($default !== null && !isset($periods[$default])) {
            throw new InvalidArgumentException(sprintf('The default period "%s" is not one of the periods.', $default));
        }
        $this->periods = $periods;
        $this->periodDefault = $default ?? (string) array_key_first($periods);
        $this->periodName = $name;
        $this->periodLabel = $label;
        $this->periodDisplay = $display;

        return $this;
    }

    /**
     * The period the request asks for, checked against periods(): its key, or the default when
     * the request has none or an unknown one. Call it with the same chart definition on the page
     * and in url()'s endpoint, to build the data for that period. The request's other
     * parameters are kept in the periods' links.
     *
     * @param array<string, mixed> $query The request's query: $_GET, $request->query->all(),
     *     $request->query().
     * @throws LogicException When the chart has no periods().
     */
    public function period(array $query = []): string
    {
        if ($this->periods === []) {
            throw new LogicException(sprintf('Chart "%s": period() needs periods().', $this->id));
        }
        $asked = $query[$this->periodName] ?? null;
        $this->period = is_string($asked) && isset($this->periods[$asked]) ? $asked : $this->periodDefault;
        unset($query[$this->periodName]);
        $this->query = $query;

        return (string) $this->period;
    }

    /**
     * Actions above the chart, top right, after the periods: a link to a full report, an export.
     *
     * @param Action ...$actions The actions, in order.
     */
    public function actions(Action ...$actions): self
    {
        array_push($this->actions, ...$actions);

        return $this;
    }

    /**
     * Updates the chart in place when a period is chosen: the period's page is fetched in the
     * background, and the chart in its answer takes this one's place, without a data endpoint.
     * The address bar follows, so a reload or Back keeps the period. With url(), the chart loads
     * its data from there instead.
     *
     * @param bool $ajax True to update it in place; false (the default) to open the page again.
     */
    public function ajax(bool $ajax = true): self
    {
        $this->ajax = $ajax;

        return $this;
    }

    /**
     * A fixed height. Without it, the chart is twice as wide as high, or square for pie,
     * doughnut, polar area, radar and gauge charts, and follows its container's width.
     *
     * @param int $height The height in pixels.
     * @throws InvalidArgumentException When $height is not above 0.
     */
    public function height(int $height): self
    {
        if ($height < 1) {
            throw new InvalidArgumentException('Chart height must be positive.');
        }

        $this->height = $height;

        return $this;
    }

    /**
     * Tells series apart without color (WCAG 1.4.1): a symbol and a line dash per series on
     * line, radar and scatter charts, shown in the legend too; fill patterns on bars and slices.
     * Options set per dataset are kept.
     *
     * @param bool $enabled True to draw them; false to turn them off. On by default for line, radar
     *     and scatter charts, off for the others.
     */
    public function patterns(bool $enabled = true): self
    {
        $this->patterns = $enabled;

        return $this;
    }

    /**
     * An ECharts theme instead of the colors of Bootstrap and the color mode:
     * - the name of a theme ECharts ships: 'vintage', 'macarons', 'dark', 'shine'...
     *   (see self::themes() for the list), loaded only when a chart uses it;
     * - the name of a theme the page registers: Caelrik.registerChartTheme('brand', {...});
     * - a theme as an array, e.g. a JSON file from the ECharts Theme Builder:
     *   json_decode(file_get_contents('brand.json'), true).
     *
     * `$dark` is used instead when the page is in dark mode (data-bs-theme="dark").
     *
     * @param string|array<string, mixed> $theme
     * @param string|array<string, mixed>|null $dark
     */
    public function theme(string|array $theme, string|array|null $dark = null): self
    {
        $this->theme = self::checkTheme($theme);
        $this->darkTheme = $dark === null ? null : self::checkTheme($dark);

        return $this;
    }

    /**
     * How the chart is drawn.
     *
     * @param string $renderer svg (the default: sharp at any zoom and in print) or canvas (faster
     *     with many thousands of points).
     * @throws InvalidArgumentException When $renderer is unknown.
     */
    public function renderer(string $renderer): self
    {
        if (!in_array($renderer, self::RENDERERS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported chart renderer "%s". Supported: %s.',
                $renderer,
                implode(', ', self::RENDERERS),
            ));
        }
        $this->renderer = $renderer;

        return $this;
    }

    /**
     * The names of the themes ECharts ships, for theme(): azul, dark, macarons, vintage…
     *
     * @return list<string>
     */
    public static function themes(): array
    {
        return self::BUILT_IN_THEMES;
    }

    /**
     * The labels and datasets, as url()'s endpoint answers them under "data":
     * json_encode(['data' => $chart->toData()]).
     *
     * @return array{labels: list<string|int|float>, datasets: list<array<string, mixed>>}
     */
    public function toData(): array
    {
        return ['labels' => $this->labels, 'datasets' => $this->datasets];
    }

    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            // With url(), the datasets given here are the first values, and their options stay.
            'data' => $this->url === null || $this->datasets !== [] ? $this->toData() : null,
            'url' => $this->url,
            // What the chart says when url() fails (chart.js).
            'texts' => $this->url === null ? null : $this->texts,
            'refresh' => $this->refresh,
            // A header (periods, actions) writes the title itself.
            'title' => $this->showTitle && !$this->hasHeader() ? $this->title : null,
            'period' => $this->periods === [] || $this->url === null ? null : [
                'name' => $this->periodName,
                'current' => $this->currentPeriod(),
                'default' => $this->periodDefault,
            ],
            'height' => $this->height,
            'patterns' => $this->patterns,
            'theme' => $this->theme === null ? null : array_filter(
                ['light' => $this->theme, 'dark' => $this->darkTheme],
                static fn (mixed $value): bool => $value !== null,
            ),
            'renderer' => $this->renderer === 'svg' ? null : $this->renderer,
            'options' => $this->options,
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    public function render(): string
    {
        if ($this->refresh !== null && $this->url === null) {
            throw new LogicException(sprintf('Chart "%s": refresh() needs url().', $this->id));
        }
        $surface = Html::tag('div', [
            'class' => 'caelrik-chart__surface',
            'role' => 'img',
            'aria-label' => $this->title,
        ], '');
        $attributes = $this->rootAttributes(['caelrik-chart']);
        if ($this->periods !== []) {
            // What is said once the chart is updated in place: "Sales: This week".
            $attributes['data-caelrik-updated'] = $this->title . ': ' . $this->periods[$this->currentPeriod()];
        }

        return Html::tag(
            'figure',
            $attributes,
            $this->renderHeader()
            . Html::tag('div', ['class' => 'caelrik-chart__canvas'], $surface) . $this->dataTable(),
        );
    }

    private function hasHeader(): bool
    {
        return $this->periods !== [] || $this->actions !== [];
    }

    private function currentPeriod(): string
    {
        return $this->period ?? (string) $this->periodDefault;
    }

    /**
     * The periods: a group of buttons, or a dropdown (a disclosure: it opens without JavaScript).
     */
    private function renderPeriods(): string
    {
        $dropdown = $this->periodDisplay === 'dropdown';
        $links = '';
        foreach ($this->periods as $key => $label) {
            $current = $key === $this->currentPeriod();
            $link = Html::tag('a', [
                'href' => '?' . http_build_query([...$this->query, $this->periodName => $key]),
                'class' => $dropdown
                    ? 'caelrik-chart__period-item'
                    : 'btn btn-sm caelrik-action-button ' . ($current ? 'btn-secondary' : 'btn-outline-secondary'),
                'aria-current' => $current ? 'true' : null,
                'data-caelrik-period' => $key,
                // Its parameter: in the browser, the link sets it in the page's current
                // address, which keeps what other charts chose.
                'data-caelrik-param' => $this->periodName,
                // With url(), chart.js loads the data itself.
                'data-caelrik-ajax' => $this->ajax && $this->url === null ? $this->id : null,
            ], Html::escape($label));
            $links .= $dropdown ? Html::tag('li', [], $link) : $link;
        }
        if (!$dropdown) {
            return Html::tag('div', [
                'class' => 'btn-group caelrik-chart__periods',
                'role' => 'group',
                'aria-label' => $this->periodLabel,
            ], $links);
        }

        // The button says the period chosen, and its name says what it is: "Period: This week".
        $summary = Html::tag('summary', [
            'class' => 'btn btn-sm caelrik-action-button btn-outline-secondary',
        ], Html::tag('span', ['class' => 'visually-hidden'], Html::escape($this->periodLabel) . ': ')
            . Html::tag(
                'span',
                ['data-caelrik-period-current' => true],
                Html::escape($this->periods[$this->currentPeriod()]),
            )
            . Icon::make('chevron-down')->render());

        return Html::tag(
            'details',
            ['class' => 'caelrik-chart__period-menu'],
            $summary . Html::tag('ul', [
                'class' => 'caelrik-chart__period-list list-unstyled',
                'aria-label' => $this->periodLabel,
            ], $links),
        );
    }

    /**
     * The title, the periods and the actions, above the chart.
     */
    private function renderHeader(): string
    {
        if (!$this->hasHeader()) {
            return '';
        }
        $tools = $this->periods === [] ? '' : $this->renderPeriods();
        foreach ($this->actions as $action) {
            $tools .= $action->render(small: true);
        }
        $title = $this->showTitle
            ? Html::tag('p', ['class' => 'caelrik-chart__title'], Html::escape($this->title))
            : '';
        $status = $this->periods !== [] && $this->url !== null
            ? Html::tag('div', [
                'class' => 'visually-hidden',
                'role' => 'status',
                'data-caelrik-chart-status' => true,
            ], '')
            : '';

        return Html::tag(
            'div',
            ['class' => 'caelrik-chart__header'],
            $title . Html::tag('div', ['class' => 'caelrik-chart__tools'], $tools) . $status,
        );
    }

    /**
     * @param string|array<string, mixed> $theme
     * @return string|array<string, mixed>
     */
    private static function checkTheme(string|array $theme): string|array
    {
        if (is_string($theme) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $theme) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Invalid chart theme name "%s": use letters, digits, "-" and "_".',
                $theme,
            ));
        }
        if (is_array($theme) && $theme === []) {
            throw new InvalidArgumentException('A chart theme array cannot be empty.');
        }

        return $theme;
    }

    /**
     * Text alternative for screen readers, from the datasets given here. Charts loaded from a
     * URL get theirs (again) from the JS wrapper.
     */
    private function dataTable(): string
    {
        if ($this->datasets === []) {
            return '';
        }

        // The corner cell heads nothing: a td, as an empty th would be a header without a name.
        $headers = Html::tag('td', [], '');
        $body = '';
        if (in_array($this->type, ['scatter', 'bubble'], true)) {
            // A row per point, named by its label (and its dataset's when there are several),
            // with its x, y (and radius) in columns.
            $axes = $this->type === 'bubble' ? ['x', 'y', 'r'] : ['x', 'y'];
            foreach ($axes as $axis) {
                $headers .= Html::tag('th', ['scope' => 'col'], $axis);
            }
            foreach ($this->datasets as $dataset) {
                foreach ($dataset['data'] as $index => $point) {
                    $name = (string) ($this->labels[$index] ?? $index + 1);
                    if (count($this->datasets) > 1) {
                        $name = $dataset['label'] . ': ' . $name;
                    }
                    $cells = Html::tag('th', ['scope' => 'row'], Html::escape($name));
                    foreach (self::coordinates($point, count($axes)) as $value) {
                        $cells .= Html::tag('td', [], Html::escape(Arr::toText($value)));
                    }
                    $body .= Html::tag('tr', [], $cells);
                }
            }
        } else {
            foreach ($this->datasets as $dataset) {
                $headers .= Html::tag('th', ['scope' => 'col'], Html::escape((string) $dataset['label']));
            }
            foreach ($this->labels as $index => $label) {
                $cells = Html::tag('th', ['scope' => 'row'], Html::escape($label));
                foreach ($this->datasets as $dataset) {
                    $cells .= Html::tag('td', [], Html::escape(Arr::toText($dataset['data'][$index] ?? null)));
                }
                $body .= Html::tag('tr', [], $cells);
            }
        }

        // A table cannot be shrunk to Bootstrap's 1px: a long one would make the page taller.
        // The div around it can.
        return Html::tag('div', ['class' => 'visually-hidden caelrik-chart__data'], Html::tag(
            'table',
            [],
            Html::tag('caption', [], Html::escape($this->title))
                . Html::tag('thead', [], Html::tag('tr', [], $headers))
                . Html::tag('tbody', [], $body),
        ));
    }

    /**
     * A point's x, y (and radius): from [x, y, r] or ['x' => …, 'y' => …, 'r' => …].
     *
     * @return list<mixed>
     */
    private static function coordinates(mixed $point, int $count): array
    {
        if (!is_array($point)) {
            return array_fill(0, $count, null);
        }
        $values = array_is_list($point) ? $point : [$point['x'] ?? null, $point['y'] ?? null, $point['r'] ?? null];

        return array_map(static fn (int $i): mixed => $values[$i] ?? null, range(0, $count - 1));
    }
}
