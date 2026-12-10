<?php

declare(strict_types=1);

namespace Caelrik\Ui;

use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use Stringable;

/**
 * Base class for every Caelrik UI component.
 *
 * Components render framework-neutral HTML. Client-side behaviour is attached by the
 * JS bundle, which looks for `data-caelrik="<name>"` and reads the JSON stored in
 * `data-caelrik-options`. No inline scripts are emitted, so pages work under a strict CSP.
 */
abstract class Component implements Stringable
{
    private static int $sequence = 0;

    protected readonly string $id;

    /** @var array<string, mixed> Raw options forwarded to the underlying JS library. */
    protected array $options = [];

    /** @var array<string, string|int|float|bool|null> */
    protected array $attributes = [];

    /** @var list<string> */
    protected array $classes = [];

    /**
     * A component with its id, the id of its root element; make() is the same. Without an id, one
     * is made from its name: grid-1, grid-2...
     */
    final public function __construct(?string $id = null)
    {
        if ($id !== null && preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $id) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid component id "%s".', $id));
        }

        $this->id = $id ?? static::name() . '-' . (++self::$sequence);
    }

    /**
     * A new component.
     *
     * @param string|null $id The root element's id: a letter, then letters, digits, - and _. Give one
     *     to find the component from JavaScript (Caelrik.updateChart('sales', …)) or from CSS; by
     *     default one of its own ('chart-3'), which changes when the page changes.
     * @throws InvalidArgumentException When $id is invalid.
     */
    public static function make(?string $id = null): static
    {
        return new static($id);
    }

    /**
     * Short name used for `data-caelrik` and the component registry (e.g. "grid").
     */
    abstract public static function name(): string;

    /**
     * Options consumed by the JS wrapper.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(): array;

    /**
     * The component's HTML. A component is also a string: echo $component, or {{ component }} in a
     * template that does not escape it.
     */
    abstract public function render(): string;

    /**
     * The root element's id.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Merges raw options for the underlying library (DataTables, ECharts, Parsley...).
     * They are applied last on the client, so they can override any generated setting.
     *
     * @param array<string, mixed> $options
     */
    public function options(array $options): static
    {
        $this->options = array_replace_recursive($this->options, $options);

        return $this;
    }

    /**
     * Any other HTML attribute on the component's root element: data-…, title.
     *
     * @param string $name The attribute's name.
     * @param string|int|float|bool|null $value Its value; true writes it alone, false or null leaves
     *     it out.
     */
    public function attribute(string $name, string|int|float|bool|null $value = true): static
    {
        $this->attributes[$name] = $value;

        return $this;
    }

    /**
     * CSS classes on the component's root element, after its own: Bootstrap's spacing ('mt-4'),
     * your own.
     *
     * @param string ...$classes The classes.
     */
    public function addClass(string ...$classes): static
    {
        array_push($this->classes, ...$classes);

        return $this;
    }

    public function __toString(): string
    {
        return $this->render();
    }

    /**
     * Attributes shared by every component root element.
     *
     * @param list<string> $baseClasses
     * @return array<string, string|int|float|bool|null>
     */
    protected function rootAttributes(array $baseClasses): array
    {
        return array_merge($this->attributes, [
            'id' => $this->id,
            'class' => Html::classes([...$baseClasses, ...$this->classes]),
            'data-caelrik' => static::name(),
            'data-caelrik-options' => json_encode(
                $this->toArray() === [] ? new \stdClass() : $this->toArray(),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
            ),
        ]);
    }
}
