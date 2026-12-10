<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use Stringable;

/**
 * The items of a menu (MenuButton, SplitButton): links, actions and dividers. PHP writes a
 * plain list that works without JavaScript; menu.js makes it an ARIA menu.
 */
trait HasMenuItems
{
    /** @var list<array{type: string, label?: string, url?: string, disabled?: bool, icon?: string|Stringable|null, action?: Action}> */
    private array $items = [];

    /**
     * A link in the menu.
     *
     * @param string $label Its text.
     * @param string $url Its URL.
     * @param bool $disabled True: shown, but it cannot be chosen.
     * @param string|Stringable|null $icon Before the label: a Bootstrap icon's name ('house'), an Icon, HTML you
     *     trust, or null for none (an action has its own:
     *     Action::icon()).
     */
    public function link(
        string $label,
        string $url,
        bool $disabled = false,
        string|Stringable|null $icon = null,
    ): static {
        $this->items[] = ['type' => 'link', 'label' => $label, 'url' => $url, 'disabled' => $disabled, 'icon' => $icon];

        return $this;
    }

    /**
     * An action in the menu: Action::link(), or Action::request() with its confirmation or its
     * form.
     *
     * @param Action $action The action.
     */
    public function action(Action $action): static
    {
        $this->items[] = ['type' => 'action', 'action' => $action];

        return $this;
    }

    /**
     * A line between groups of items.
     */
    public function divider(): static
    {
        $this->items[] = ['type' => 'divider'];

        return $this;
    }

    private function renderItems(string $id): string
    {
        $html = '';
        $modals = '';
        foreach ($this->items as $item) {
            if ($item['type'] === 'divider') {
                $html .= Html::tag('li', ['class' => 'caelrik-menu-divider'], '');
                continue;
            }
            if ($item['type'] === 'action') {
                $html .= Html::tag('li', [], $item['action']->render(modal: false));
                $modals .= $item['action']->renderModal();
                continue;
            }
            $label = Icon::beside(Icon::from($item['icon'] ?? null), Html::escape($item['label']));
            $html .= Html::tag('li', [], $item['disabled'] ?? false
                ? Html::tag('span', ['class' => 'caelrik-menu-item', 'data-disabled' => true], $label)
                : Html::tag('a', ['class' => 'caelrik-menu-item', 'href' => $item['url']], $label));
        }

        return Html::tag('ul', ['class' => 'caelrik-menu-list list-unstyled', 'id' => $id], $html) . $modals;
    }
}
