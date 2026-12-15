<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Support\Html;
use InvalidArgumentException;
use LogicException;

/**
 * Toast notifications on Bootstrap's toasts, typically from flash messages after a redirect.
 * Caelrik's script places, announces and closes them: no library, and no need for
 * Bootstrap's script.
 *
 * Messages are always treated as text, never HTML. Errors stay until dismissed by
 * default, so they cannot disappear before being read. Without JavaScript the messages
 * are shown as Bootstrap alerts.
 */
final class Notification extends Component
{
    public const TYPES = ['success', 'error', 'info', 'warning'];

    /** Flash keys commonly used by frameworks, mapped to notification types. */
    private const FLASH_TYPES = [
        'success' => 'success', 'status' => 'success', 'message' => 'info', 'notice' => 'info',
        'info' => 'info', 'warning' => 'warning', 'error' => 'error', 'danger' => 'error',
    ];

    private const ALERT_CLASSES = [
        'success' => 'success', 'error' => 'danger', 'info' => 'info', 'warning' => 'warning',
    ];

    /** @var list<array{type: string, message: string}> */
    private array $messages = [];

    private string $x = 'right';

    private string $y = 'top';

    private int $duration = 5000;

    private int $errorDuration = 0;

    private bool $dismissible = true;

    private ?string $dismissLabel = null;

    public static function name(): string
    {
        return 'notification';
    }

    /**
     * Adds a message, shown as a toast with JavaScript and as an alert without it. Empty messages
     * are left out.
     *
     * @param string $type success, error, info or warning.
     * @param string $message The text, escaped.
     * @throws InvalidArgumentException When $type is unknown.
     */
    public function add(string $type, string $message): self
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown notification type "%s". Supported: %s.',
                $type,
                implode(', ', self::TYPES),
            ));
        }

        if (trim($message) !== '') {
            $this->messages[] = ['type' => $type, 'message' => $message];
        }

        return $this;
    }

    /**
     * Adds a success message: add('success', $message).
     *
     * @param string $message The text.
     */
    public function success(string $message): self
    {
        return $this->add('success', $message);
    }

    /**
     * Adds an error message: add('error', $message). Errors stay until dismissed, unless
     * errorDuration().
     *
     * @param string $message The text.
     */
    public function error(string $message): self
    {
        return $this->add('error', $message);
    }

    /**
     * Adds an information message: add('info', $message).
     *
     * @param string $message The text.
     */
    public function info(string $message): self
    {
        return $this->add('info', $message);
    }

    /**
     * Adds a warning: add('warning', $message).
     *
     * @param string $message The text.
     */
    public function warning(string $message): self
    {
        return $this->add('warning', $message);
    }

    /**
     * Adds flash messages: key => message or list of messages. Common keys are mapped
     * (status → success, danger → error, notice → info...); unknown keys are ignored.
     *
     * Laravel:  ->fromFlash(session()->only(['success', 'status', 'error', 'warning', 'info']))
     * Symfony:  ->fromFlash($request->getSession()->getFlashBag()->all())
     *
     * @param array<string, mixed> $flash
     */
    public function fromFlash(array $flash): self
    {
        foreach ($flash as $key => $messages) {
            $type = self::FLASH_TYPES[strtolower((string) $key)] ?? null;
            if ($type === null) {
                continue;
            }

            foreach ((array) $messages as $message) {
                if (is_string($message)) {
                    $this->add($type, $message);
                }
            }
        }

        return $this;
    }

    /**
     * Where the toasts show on the screen.
     *
     * @param string $x left, center or right (the default).
     * @param string $y top (the default) or bottom.
     * @throws InvalidArgumentException When a value is another.
     */
    public function position(string $x, string $y): self
    {
        if (!in_array($x, ['left', 'center', 'right'], true) || !in_array($y, ['top', 'bottom'], true)) {
            throw new InvalidArgumentException(sprintf('Invalid position "%s %s".', $x, $y));
        }

        $this->x = $x;
        $this->y = $y;

        return $this;
    }

    /**
     * How long success, info and warning toasts stay.
     *
     * @param int $milliseconds 5000 by default; 0 keeps them until dismissed.
     */
    public function duration(int $milliseconds): self
    {
        $this->duration = max(0, $milliseconds);

        return $this;
    }

    /**
     * How long error toasts stay.
     *
     * @param int $milliseconds 0 (the default) keeps them until dismissed.
     */
    public function errorDuration(int $milliseconds): self
    {
        $this->errorDuration = max(0, $milliseconds);

        return $this;
    }

    /**
     * A dismiss button on each toast (the default).
     *
     * @param bool $dismissible False to leave them out.
     */
    public function dismissible(bool $dismissible = true): self
    {
        $this->dismissible = $dismissible;

        return $this;
    }

    /**
     * The accessible name of the dismiss buttons: "Dismiss notification" by default.
     *
     * @param string $label The name.
     */
    public function dismissLabel(string $label): self
    {
        $this->dismissLabel = $label;

        return $this;
    }

    /**
     * The messages added, in order.
     *
     * @return list<array{type: string, message: string}>
     */
    public function getMessages(): array
    {
        return $this->messages;
    }

    /**
     * Toasts have no library options: they are Caelrik's own. Set them with position(),
     * duration(), errorDuration(), dismissible() and dismissLabel().
     *
     * @param array<string, mixed> $options
     * @throws LogicException Always.
     */
    public function options(array $options): static
    {
        throw new LogicException(
            'Notification has no library options: use position(), duration(), errorDuration(), dismissible()'
            . ' and dismissLabel().',
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'messages' => $this->messages,
            'position' => ['x' => $this->x, 'y' => $this->y],
            'duration' => $this->duration,
            'errorDuration' => $this->errorDuration,
            'dismissible' => $this->dismissible,
            'labels' => $this->dismissLabel === null ? null : ['dismiss' => $this->dismissLabel],
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    public function render(): string
    {
        $alerts = '';
        foreach ($this->messages as $message) {
            $alerts .= Html::tag('div', [
                'class' => 'alert alert-' . self::ALERT_CLASSES[$message['type']],
                'role' => $message['type'] === 'error' ? 'alert' : 'status',
            ], Html::escape($message['message']));
        }

        return Html::tag(
            'div',
            $this->rootAttributes(['caelrik-notification']),
            $alerts === '' ? '' : Html::tag('noscript', [], $alerts),
        );
    }
}
