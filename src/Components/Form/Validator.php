<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components\Form;

use Caelrik\Ui\Support\Arr;

/**
 * Checks submitted values against a form's own rules, on the server, as the browser does
 * (resources/js/validation.js): the same rules, in the same order, with the same messages.
 * The server also refuses what the page does not let the user send: a choice that is not
 * one of the field's, a value of the wrong kind, too many or too few repeater rows.
 * Form::validate() uses it.
 *
 * @internal Used by Caelrik itself: it can change in any release.
 */
final class Validator
{
    /** The HTML specification's e-mail address: what a browser accepts in type="email". */
    private const EMAIL = '/^[a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?'
        . '(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$/D';

    private const NUMBER = '/^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/iD';

    /** What a browser's date, time and date-time inputs submit. */
    private const FORMATS = [
        'date' => '/^\d{4,}-\d{2}-\d{2}$/D',
        'time' => '/^\d{2}:\d{2}(:\d{2}(\.\d{1,3})?)?$/D',
        'datetime-local' => '/^\d{4,}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,3})?)?$/D',
    ];

    /** Types with min and max. */
    private const BOUNDED = ['number', 'range', 'date', 'time', 'datetime-local'];

    /** Web addresses that need a host, as the browser's URL parser says. */
    private const HOSTED_SCHEMES = ['http', 'https', 'ftp', 'ws', 'wss'];

    /**
     * A validator of the submitted values, with the form's messages.
     *
     * @param array<string, mixed> $input The submitted values.
     * @param array<string, string> $messages The form's messages (Form::LABELS, translated by labels()).
     */
    public function __construct(private readonly array $input, private readonly array $messages)
    {
    }

    /**
     * A field's errors, keyed as errors() reads them: its key ("address.city"), or one of its
     * parts ("stay.end", "headers.2.key").
     *
     * @param string $key The field's key in the input.
     * @return array<string, string>
     */
    public function field(Field $field, string $key): array
    {
        $rules = $field->validationRules();
        $disabled = self::isOn($rules['attributes']['disabled'] ?? null);
        if ($disabled || in_array($rules['type'], ['hidden', 'file'], true)) {
            return [];
        }
        $value = Arr::get($this->input, $key);

        return match ($rules['type']) {
            'period' => $this->period($rules, $key, $value),
            'keyvalue' => $this->keyValue($rules, $key, $value),
            default => $this->one($rules, $key, $value),
        };
    }

    /**
     * A repeater's errors: its number of rows, under its own key, then each row's fields
     * ("lines.2.qty").
     *
     * @param array{min: int, max: ?int, schema: list<Field>} $rules Repeater::validationRules().
     * @return array<string, string>
     */
    public function repeater(string $name, string $key, array $rules): array
    {
        $rows = Arr::get($this->input, $key);
        $rows = array_filter(
            is_array($rows) ? $rows : [],
            static fn (int|string $row): bool => preg_match('/^[A-Za-z0-9_-]+$/', (string) $row) === 1,
            ARRAY_FILTER_USE_KEY,
        );

        $errors = [];
        if (count($rows) < $rules['min']) {
            $errors[$key] = $this->text('minRows', (string) $rules['min'], null);
        } elseif ($rules['max'] !== null && count($rows) > $rules['max']) {
            $errors[$key] = $this->text('maxRows', (string) $rules['max'], null);
        }
        foreach (array_keys($rows) as $row) {
            foreach ($rules['schema'] as $field) {
                $copy = $field->withName($name . '[' . $row . '][' . $field->getName() . ']');
                $errors += $this->field($copy, $key . '.' . $row . '.' . self::key($field->getName()));
            }
        }

        return $errors;
    }

    /**
     * Maps `address[city]` to the `address.city` key used by error bags and old input.
     */
    public static function key(string $name): string
    {
        return rtrim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    }

    /**
     * A field with one value, or with a list of them (a select with several, a checkbox group).
     *
     * @param array<string, mixed> $rules
     * @return array<string, string>
     */
    private function one(array $rules, string $key, mixed $value): array
    {
        $broken = $this->brokenRule($rules, $value);
        if ($broken === null) {
            return [];
        }
        [$rule, $bound] = $broken;

        return [$key => $this->message($rules, $rule, $bound)];
    }

    /**
     * The first rule a value breaks, as [rule, value for the message], or null.
     *
     * @param array<string, mixed> $rules
     * @return array{0: string, 1: string}|null
     */
    private function brokenRule(array $rules, mixed $value, ?string $type = null): ?array
    {
        $type ??= $rules['type'];
        $attributes = $rules['attributes'];
        if ($rules['multiple']) {
            return $this->brokenList($rules, $value);
        }
        if (is_array($value)) {
            return ['invalid', ''];
        }
        $text = self::textOf($value);
        $empty = match ($type) {
            'checkbox', 'switch' => !self::isOn($value),
            // An empty editor sends its paragraph: "<p><br></p>".
            'editor' => trim(strip_tags($text)) === '',
            default => trim($text) === '',
        };

        if ($empty) {
            if ($rules['required']) {
                return [$type === 'signature' ? 'signature' : 'required', ''];
            }

            return null;
        }

        if (($type === 'select' || $type === 'radio') && !$rules['freeChoices'] && !self::isChoice($rules, $text)) {
            return ['choice', ''];
        }
        if ($type === 'rating' && !in_array($text, array_map('strval', range(1, $rules['stars'])), true)) {
            return ['choice', ''];
        }
        if ($type === 'signature' && str_starts_with($text, 'data:') && Field::signatureImage($text) === null) {
            return ['signature', ''];
        }
        if ($type === 'color' && preg_match('/^#[0-9a-fA-F]{6}$/D', $text) !== 1) {
            return ['invalid', ''];
        }
        if (isset(self::FORMATS[$type]) && preg_match(self::FORMATS[$type], $text) !== 1) {
            return ['invalid', ''];
        }
        if ($type === 'email' && preg_match(self::EMAIL, $text) !== 1) {
            return ['email', ''];
        }
        if ($type === 'url' && !self::isUrl($text)) {
            return ['url', ''];
        }
        if (($type === 'number' || $type === 'range') && preg_match(self::NUMBER, trim($text)) !== 1) {
            return ['number', ''];
        }

        // A browser counts a line break as one character; the form sends two (\r\n).
        $length = mb_strlen(str_replace("\r\n", "\n", $text));
        if ($type === 'otp') {
            $attributes['maxlength'] = $rules['codeLength'];
            $attributes['pattern'] = sprintf(
                $rules['alphanumeric'] ? '[A-Za-z0-9]{%d}' : '[0-9]{%d}',
                $rules['codeLength'],
            );
        }
        $shortest = (int) ($attributes['minlength'] ?? 0);
        if ($shortest > 0 && $length < $shortest) {
            return ['minLength', (string) $shortest];
        }
        if (isset($attributes['maxlength']) && $length > (int) $attributes['maxlength']) {
            return ['maxLength', (string) $attributes['maxlength']];
        }
        $pattern = $attributes['pattern'] ?? null;
        if (is_string($pattern) && $pattern !== '' && !self::matches($pattern, $text)) {
            return ['pattern', ''];
        }

        if (in_array($type, self::BOUNDED, true)) {
            // A range slider cannot go past its ends: 0 and 100 unless set.
            $min = $attributes['min'] ?? ($type === 'range' ? 0 : null);
            $max = $attributes['max'] ?? ($type === 'range' ? 100 : null);
            if ($min !== null && $min !== '' && self::compare($text, (string) $min) < 0) {
                return ['min', (string) $min];
            }
            if ($max !== null && $max !== '' && self::compare($text, (string) $max) > 0) {
                return ['max', (string) $max];
            }
        }
        $step = $attributes['step'] ?? null;
        $min = isset($attributes['min']) ? (string) $attributes['min'] : null;
        $stepped = $type === 'number' || $type === 'range';
        if ($stepped && $step !== null && $step !== 'any' && !self::inStep($text, (string) $step, $min)) {
            return ['step', (string) $step];
        }
        $other = $rules['equalTo'] === null ? null : self::textOf(Arr::get($this->input, self::key($rules['equalTo'])));
        if ($other !== null && $text !== $other) {
            return ['equalTo', ''];
        }

        return null;
    }

    /**
     * The rules of a field that sends a list: required, each value one of its choices, and
     * the number of choices.
     *
     * @param array<string, mixed> $rules
     * @return array{0: string, 1: string}|null
     */
    private function brokenList(array $rules, mixed $value): ?array
    {
        $values = match (true) {
            is_array($value) => array_values($value),
            $value === null || $value === '' => [],
            default => [$value],
        };
        foreach ($values as $item) {
            if (is_array($item)) {
                return ['invalid', ''];
            }
        }
        $values = array_values(array_filter(
            array_map(self::textOf(...), $values),
            static fn (string $item): bool => $item !== '',
        ));

        if ($values === []) {
            return $rules['required'] ? ['required', ''] : null;
        }
        if (!$rules['freeChoices']) {
            foreach ($values as $item) {
                if (!self::isChoice($rules, $item)) {
                    return ['choice', ''];
                }
            }
        }
        if ($rules['minChoices'] !== null && count($values) < $rules['minChoices']) {
            return ['minChoices', (string) $rules['minChoices']];
        }
        if ($rules['maxChoices'] !== null && count($values) > $rules['maxChoices']) {
            return ['maxChoices', (string) $rules['maxChoices']];
        }

        return null;
    }

    /**
     * A date range: each end, and the end on or after the start ("stay.start", "stay.end").
     *
     * @param array<string, mixed> $rules
     * @return array<string, string>
     */
    private function period(array $rules, string $key, mixed $value): array
    {
        if ($value !== null && !is_array($value)) {
            return [$key . '.start' => $this->message($rules, 'invalid', '')];
        }
        $errors = [];
        $start = $value['start'] ?? null;
        foreach (['start', 'end'] as $part) {
            $partValue = $value[$part] ?? null;
            $broken = $this->brokenRule($rules, $partValue, $rules['periodType']);
            if ($broken === null && $part === 'end' && !is_array($start) && !is_array($partValue)) {
                $from = self::textOf($start);
                $to = self::textOf($partValue);
                // Before min, which follows the start: one message, the one that says why.
                if ($from !== '' && $to !== '' && self::compare($to, $from) < 0) {
                    $broken = ['after', ''];
                }
            }
            if ($broken !== null) {
                $errors[$key . '.' . $part] = $this->message($rules, $broken[0], $broken[1]);
            }
        }

        return $errors;
    }

    /**
     * A key-value list: a key in the first row when required, a key for each value, each key
     * once, and the field's rules on every key and value ("headers.2.key").
     *
     * @param array<string, mixed> $rules
     * @return array<string, string>
     */
    private function keyValue(array $rules, string $key, mixed $value): array
    {
        $rows = is_array($value) ? $value : [];
        // Each key and value has the field's lengths and pattern, as a text input.
        $pairRules = ['type' => 'text', 'required' => false, 'multiple' => false, 'equalTo' => null] + $rules;
        $errors = [];
        $keys = [];
        $first = true;
        foreach ($rows as $index => $row) {
            $rowKey = $key . '.' . $index . '.key';
            if (!is_array($row) || is_array($row['key'] ?? null) || is_array($row['value'] ?? null)) {
                $errors[$rowKey] = $this->message($rules, 'invalid', '');
                continue;
            }
            $name = trim(self::textOf($row['key'] ?? null));
            $content = self::textOf($row['value'] ?? null);
            $broken = match (true) {
                $first && $rules['required'] && $name === '' => ['required', ''],
                $name === '' && trim($content) !== '' => ['keyNeeded', ''],
                $name !== '' && in_array($name, $keys, true) => ['keyUnique', ''],
                default => $this->brokenRule($pairRules, $row['key'] ?? null, 'text'),
            };
            if ($broken !== null) {
                $errors[$rowKey] = $this->message($rules, $broken[0], $broken[1]);
            } elseif (($valueRule = $this->brokenRule($pairRules, $content, 'text')) !== null) {
                $errors[$key . '.' . $index . '.value'] = $this->message($rules, $valueRule[0], $valueRule[1]);
            }
            if ($name !== '') {
                $keys[] = $name;
            }
            $first = false;
        }
        if ($rows === [] && $rules['required']) {
            $errors[$key . '.0.key'] = $this->message($rules, 'required', '');
        }

        return $errors;
    }

    /**
     * A rule's message: the field's message(), then the field's own text for the rule, then
     * the form's.
     *
     * @param array<string, mixed> $rules
     */
    private function message(array $rules, string $rule, string $bound): string
    {
        $own = match (true) {
            $rules['type'] === 'signature' => $rules['signatureMissing'],
            $rules['type'] === 'otp' => sprintf(
                $rules['alphanumeric'] ? 'Enter the %d-character code.' : 'Enter the %d-digit code.',
                $rules['codeLength'],
            ),
            $rules['type'] === 'keyvalue' && in_array($rule, ['required', 'keyNeeded'], true) => $rules['keyMissing'],
            $rules['type'] === 'keyvalue' && $rule === 'keyUnique' => $rules['keyDuplicate'],
            default => null,
        };

        return $this->text($rule, $bound, $rules['message'] ?? $own);
    }

    private function text(string $rule, string $bound, ?string $own): string
    {
        return str_replace('%s', $bound, $own ?? $this->messages[$rule]);
    }

    /**
     * @param array<string, mixed> $rules
     */
    private static function isChoice(array $rules, string $value): bool
    {
        foreach (array_keys($rules['choices']) as $choice) {
            if ((string) $choice === $value) {
                return true;
            }
        }

        return false;
    }

    private static function isOn(mixed $value): bool
    {
        return $value !== null && $value !== false && $value !== '' && $value !== '0' && $value !== 0;
    }

    private static function textOf(mixed $value): string
    {
        return is_array($value) ? '' : Arr::toText($value);
    }

    /**
     * A web address the browser's URL parser accepts: a scheme, and a host for the web's.
     */
    private static function isUrl(string $text): bool
    {
        $text = trim($text);
        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.-]*):(\S*)$/D', $text, $parts) !== 1) {
            return false;
        }
        if (!in_array(strtolower($parts[1]), self::HOSTED_SCHEMES, true)) {
            return true;
        }
        $host = parse_url($text, PHP_URL_HOST);

        return str_starts_with($parts[2], '//') && is_string($host) && $host !== '';
    }

    /**
     * The whole value matches, as the browser checks pattern; an invalid pattern checks nothing.
     */
    private static function matches(string $pattern, string $text): bool
    {
        $result = @preg_match('~^(?:' . str_replace('~', '\~', $pattern) . ')$~uD', $text);

        return $result !== 0;
    }

    /**
     * Compares numbers as numbers, and dates and times as text: 17:00 and 17:00:00 are the
     * same time.
     */
    private static function compare(string $value, string $bound): int
    {
        if (preg_match(self::NUMBER, $value) === 1 && preg_match(self::NUMBER, $bound) === 1) {
            return (float) $value <=> (float) $bound;
        }
        $withSeconds = static fn (string $text): string
            => (string) preg_replace('/(^|T)(\d{2}:\d{2})$/D', '$1$2:00', $text);

        return $withSeconds($value) <=> $withSeconds($bound);
    }

    private static function inStep(string $text, string $step, ?string $min): bool
    {
        $size = (float) $step;
        if (!($size > 0)) {
            return true;
        }
        $base = $min !== null && preg_match(self::NUMBER, $min) === 1 ? (float) $min : 0.0;
        $steps = ((float) $text - $base) / $size;

        return abs($steps - round($steps)) < 1e-9;
    }
}
