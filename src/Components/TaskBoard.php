<?php

declare(strict_types=1);

namespace Caelrik\Ui\Components;

use Caelrik\Ui\Component;
use Caelrik\Ui\Data\CardMove;
use Caelrik\Ui\Data\DataRequest;
use Caelrik\Ui\Data\InvalidBoardChange;
use Caelrik\Ui\Data\InvalidCardMove;
use Caelrik\Ui\Data\NewCard;
use Caelrik\Ui\Data\NewColumn;
use Caelrik\Ui\Support\Arr;
use Caelrik\Ui\Support\Html;
use Caelrik\Ui\Support\Icon;
use InvalidArgumentException;
use LogicException;

/**
 * A task board (Kanban): columns of cards that move from one column to another.
 *
 * Every card has a "Move to" choice and button: a form that posts without JavaScript, and
 * a way to move cards without dragging (WCAG 2.5.7). With JavaScript, cards are also dragged
 * (SortableJS), and moved from the keyboard: Space picks a card up, the arrow keys move it,
 * Space drops it and Escape cancels, each step announced. A move is sent to moveUrl().
 *
 * With createUrl(), each column has an Add a card button; with columnUrl(), the board has an
 * Add a column button. Their forms open as popovers and post without JavaScript; with it, they
 * are sent in the page and the board is drawn again from the answer.
 *
 *     TaskBoard::make('sprint')->label('Sprint')
 *         ->columns(['todo' => 'To do', 'doing' => ['label' => 'In progress', 'limit' => 3], 'done' => 'Done'])
 *         ->cards($tasks, column: 'status')->description('summary')->meta('owner')
 *         ->moveUrl('/tasks/{id}/move')->createUrl('/tasks')->columnUrl('/columns')->csrf($token);
 */
final class TaskBoard extends Component
{
    public const LABELS = [
        'move' => 'Move',
        'moveTo' => 'Move {card} to',
        'help' => 'Press Space to pick up a card. Move it with the arrow keys, then press Space to drop it, '
            . 'or Escape to cancel.',
        'grabbed' => 'Picked up {card}, in {column}, position {position} of {count}.',
        'over' => '{card}: {column}, position {position} of {count}.',
        'moved' => 'Moved {card} to {column}, position {position} of {count}.',
        'cancelled' => 'Move cancelled. {card} is back in {column}.',
        'failed' => 'The card could not be moved. It is back in {column}.',
        'full' => '{column} is full.',
        'count' => '{count} cards',
        'countOne' => '1 card',
        'countLimit' => '{count} of {limit} cards',
        'invalid' => 'Choose a column of the board.',
        'addCard' => 'Add a card',
        'addCardTo' => 'Add a card to {column}',
        'addColumn' => 'Add a column',
        'cardTitle' => 'Title',
        'cardDescription' => 'Description',
        'columnName' => 'Name',
        'columnLimit' => 'Most cards',
        'columnLimitHelp' => 'Leave it empty for no limit.',
        'cardAdded' => 'Added {card} to {column}.',
        'columnAdded' => 'Added the column {column}.',
        'changeFailed' => 'The board could not be changed.',
        'cardInvalid' => 'Write a title of 200 characters at most, and a description of 2000 at most.',
        'columnInvalid' => 'Write a name of 100 characters at most, and a number of cards above 0, or nothing.',
        'nameTaken' => 'There is already a column named {column}.',
    ];

    private ?string $label = null;

    /** @var array<string, array{label: string, limit: ?int}> */
    private array $columns = [];

    /** @var list<array<string, mixed>> */
    private array $cards = [];

    private string $idField = 'id';
    private string $columnField = 'status';
    private string $titleField = 'title';
    private ?string $descriptionField = null;

    /** @var list<string> */
    private array $metaFields = [];
    private ?string $linkTemplate = null;
    private ?string $moveUrl = null;
    private string $moveMethod = 'PATCH';
    private ?string $createUrl = null;
    private ?string $columnUrl = null;
    private ?string $csrfToken = null;
    private string $csrfField = '_token';
    private string $csrfHeader = 'X-CSRF-TOKEN';
    private int $headingLevel = 2;

    /** @var array<string, string> */
    private array $labels = self::LABELS;

    public static function name(): string
    {
        return 'taskboard';
    }

    /**
     * The board's accessible name: it is a region named "Sprint 12", for example.
     *
     * @param string $label The board's name.
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The columns, in order. A limit stops cards from being dropped into a full column in the
     * browser; check it on the server too (newCard() and your move endpoint). Without
     * columnUrl(), a board needs one column at least: render() throws a LogicException without.
     *
     * @param array<string|int, string|array{label: string, limit?: int|null}> $columns Key =>
     *     label (['todo' => 'To do', 'done' => 'Done']), or key => ['label' => 'Doing', 'limit' =>
     *     3]. A key is letters, digits, - and _: it is what a card's column field holds.
     * @throws InvalidArgumentException When a key is invalid, or a limit is not a number above 0.
     */
    public function columns(array $columns): self
    {
        $this->columns = [];
        foreach ($columns as $key => $column) {
            $key = (string) $key;
            if ($key === '' || preg_match('/^[A-Za-z0-9_-]+$/', $key) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'Invalid column key "%s": use letters, digits, - and _.',
                    $key,
                ));
            }
            $label = is_array($column) ? ($column['label'] ?? $key) : $column;
            $limit = is_array($column) ? ($column['limit'] ?? null) : null;
            if ($limit !== null && (!is_int($limit) || $limit < 1)) {
                throw new InvalidArgumentException(sprintf('The limit of column "%s" is a number above 0.', $key));
            }
            $this->columns[$key] = ['label' => (string) $label, 'limit' => $limit];
        }

        return $this;
    }

    /**
     * The cards, from rows (arrays), in order within each column. Cards whose column is not on
     * the board are left out.
     *
     * @param iterable<array<string, mixed>> $rows The rows: a database result as arrays.
     * @param string $id The field holding a card's id ('id'), sent with its moves.
     * @param string $column The field holding its column's key ('status').
     * @param string $title The field holding its title ('title').
     * @throws InvalidArgumentException When a field name is invalid.
     */
    public function cards(iterable $rows, string $id = 'id', string $column = 'status', string $title = 'title'): self
    {
        foreach ([$id, $column, $title] as $field) {
            self::field($field);
        }
        $this->idField = $id;
        $this->columnField = $column;
        $this->titleField = $title;
        $this->cards = [];
        foreach ($rows as $row) {
            $this->cards[] = $row;
        }

        return $this;
    }

    /**
     * A paragraph under each card's title, from this field; null for none.
     *
     * @param string|null $field The field ('summary'); 'a.b' reads a nested field.
     * @throws InvalidArgumentException When the field name is invalid.
     */
    public function description(?string $field): self
    {
        $this->descriptionField = $field === null ? null : self::field($field);

        return $this;
    }

    /**
     * Short texts under each card's title and description, one per field ('assignee',
     * 'due'); empty values are left out.
     *
     * @param string ...$fields The fields.
     * @throws InvalidArgumentException When a field name is invalid.
     */
    public function meta(string ...$fields): self
    {
        $this->metaFields = array_map(self::field(...), array_values($fields));

        return $this;
    }

    /**
     * Makes each card's title a link.
     *
     * @param string|null $template The URL, where {field} takes the card's value, URL-encoded:
     *     '/tasks/{id}'. Null for no link.
     */
    public function link(?string $template): self
    {
        $this->linkTemplate = $template;

        return $this;
    }

    /**
     * Where a move is sent: a form-encoded POST with `column`, `position` (from 0; left out
     * without JavaScript), `_method` and the CSRF token. Read it with cardMove(); answer a refused
     * move with a 422 and InvalidCardMove::toArray(): the card goes back. Without it, cards cannot
     * be moved.
     *
     * @param string $url The endpoint, where {id} is the card's id: '/tasks/{id}/move'.
     * @param string $method PATCH (the default), PUT or POST, sent in `_method`.
     * @throws InvalidArgumentException When $method is another.
     */
    public function moveUrl(string $url, string $method = 'PATCH'): self
    {
        $method = strtoupper($method);
        if (!in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            throw new InvalidArgumentException(sprintf('Moves are sent with POST, PUT or PATCH, not %s.', $method));
        }
        $this->moveUrl = $url;
        $this->moveMethod = $method;

        return $this;
    }

    /**
     * Gives each column an Add a card button, whose form posts here: `title`, `column`,
     * `description` (with description()) and the CSRF token. Read it with newCard(), save the card
     * and redirect back to the board's page (303), or answer with the page; refuse it with a 422
     * and InvalidBoardChange::toArray(). With JavaScript, the board is drawn from that page.
     *
     * @param string|null $url The endpoint; null removes the buttons.
     */
    public function createUrl(?string $url): self
    {
        $this->createUrl = $url;

        return $this;
    }

    /**
     * Gives the board an Add a column button, whose form posts here: `name`, `limit` (empty for
     * none) and the CSRF token. Read it with newColumn(), save the column and redirect back to
     * the board's page (303), as for createUrl(). A board with it may start with no columns.
     *
     * @param string|null $url The endpoint; null removes the button.
     */
    public function columnUrl(?string $url): self
    {
        $this->columnUrl = $url;

        return $this;
    }

    /**
     * Adds a CSRF token to the forms (a hidden field) and to the requests the script sends (a
     * header).
     *
     * @param string $token The token: csrf_token() in Laravel, the token manager's in Symfony.
     * @param string $field The hidden field's name: '_token' by default.
     * @param string $header The request header's name: 'X-CSRF-TOKEN' by default.
     */
    public function csrf(string $token, string $field = '_token', string $header = 'X-CSRF-TOKEN'): self
    {
        $this->csrfToken = $token;
        $this->csrfField = $field;
        $this->csrfHeader = $header;

        return $this;
    }

    /**
     * The columns' heading level; the cards' titles are one level below.
     *
     * @param int $level 2 (the default) to 5: one below the heading above the board.
     * @throws InvalidArgumentException When $level is outside 2 to 5.
     */
    public function headingLevel(int $level): self
    {
        if ($level < 2 || $level > 5) {
            throw new InvalidArgumentException('A board column heading is h2 to h5.');
        }
        $this->headingLevel = $level;

        return $this;
    }

    /**
     * Translates the board's texts: TaskBoard::LABELS lists every key with its English text
     * ('move', 'moveTo' with {card}, the keyboard help and announcements, the forms and their
     * messages).
     *
     * @param array<string, string> $labels Text by key.
     * @throws InvalidArgumentException When a key is unknown.
     */
    public function labels(array $labels): self
    {
        foreach ($labels as $key => $text) {
            if (!array_key_exists($key, self::LABELS)) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown board label "%s". Available: %s.',
                    $key,
                    implode(', ', array_keys(self::LABELS)),
                ));
            }
            $this->labels[$key] = $text;
        }

        return $this;
    }

    /**
     * Reads a move the browser sent ($_POST): a column of the board, and a position from 0.
     *
     * @param array<string, mixed> $input
     * @throws InvalidCardMove With a message for the user (answer it with a 422).
     */
    public function cardMove(array $input): CardMove
    {
        $column = is_string($input['column'] ?? null) ? $input['column'] : '';
        if (!isset($this->columns[$column])) {
            throw new InvalidCardMove($this->labels['invalid']);
        }
        $position = $input['position'] ?? null;
        if ($position === null || $position === '') {
            return new CardMove($column, null);
        }
        if (!is_scalar($position) || preg_match('/^\d{1,9}$/', (string) $position) !== 1) {
            throw new InvalidCardMove($this->labels['invalid']);
        }

        return new CardMove($column, (int) $position);
    }

    /**
     * Reads an Add a card form ($_POST): a title of 200 characters at most, a column of the board
     * that is not full, and a description of 2000 characters at most.
     *
     * @param array<mixed> $input
     * @throws InvalidBoardChange With a message for the user (answer it with a 422).
     */
    public function newCard(array $input): NewCard
    {
        $column = is_string($input['column'] ?? null) ? $input['column'] : '';
        if (!isset($this->columns[$column])) {
            throw new InvalidBoardChange($this->labels['invalid']);
        }
        $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
        $description = $input['description'] ?? '';
        if (
            $title === '' || mb_strlen($title) > 200
            || !is_string($description) || mb_strlen(trim($description)) > 2000
        ) {
            throw new InvalidBoardChange($this->labels['cardInvalid']);
        }
        $limit = $this->columns[$column]['limit'];
        if ($limit !== null && count($this->cardsOf($column)) >= $limit) {
            $label = $this->columns[$column]['label'];
            throw new InvalidBoardChange(strtr($this->labels['full'], ['{column}' => $label]));
        }

        return new NewCard($title, $column, trim($description) === '' ? null : trim($description));
    }

    /**
     * Reads an Add a column form ($_POST): a name of 100 characters at most that no column has,
     * and a limit above 0 or nothing. Its key is made from its name, unlike the board's keys.
     *
     * @param array<mixed> $input
     * @throws InvalidBoardChange With a message for the user (answer it with a 422).
     */
    public function newColumn(array $input): NewColumn
    {
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $limit = $input['limit'] ?? '';
        if (
            $name === '' || mb_strlen($name) > 100
            || !is_string($limit) || ($limit !== '' && preg_match('/^[1-9]\d{0,5}$/', trim($limit)) !== 1)
        ) {
            throw new InvalidBoardChange($this->labels['columnInvalid']);
        }
        foreach ($this->columns as $column) {
            if (mb_strtolower($column['label']) === mb_strtolower($name)) {
                throw new InvalidBoardChange(strtr($this->labels['nameTaken'], ['{column}' => $column['label']]));
            }
        }
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii === false ? $name : $ascii)), '-');
        $base = substr($base === '' ? 'column' : $base, 0, 50);
        $key = $base;
        for ($number = 2; isset($this->columns[$key]); $number++) {
            $key = $base . '-' . $number;
        }

        return new NewColumn($key, $name, trim($limit) === '' ? null : (int) trim($limit));
    }

    public function toArray(): array
    {
        $columns = [];
        foreach ($this->columns as $key => $column) {
            $columns[] = array_filter(
                ['key' => (string) $key, 'label' => $column['label'], 'limit' => $column['limit']],
                static fn (mixed $value): bool => $value !== null,
            );
        }

        return array_filter([
            'columns' => $columns,
            'moveUrl' => $this->moveUrl,
            'method' => $this->moveUrl === null ? null : $this->moveMethod,
            'csrf' => $this->csrfToken === null ? null : [
                'token' => $this->csrfToken,
                'field' => $this->csrfField,
                'header' => $this->csrfHeader,
            ],
            'editable' => $this->createUrl !== null || $this->columnUrl !== null ? true : null,
            'labels' => $this->labels,
            'options' => $this->options,
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    public function render(): string
    {
        if ($this->columns === [] && $this->columnUrl === null) {
            throw new LogicException(sprintf('Task board "%s" has no columns.', $this->id));
        }

        $byColumn = [];
        foreach (array_keys($this->columns) as $key) {
            $byColumn[$key] = $this->cardsOf((string) $key);
        }

        $help = $this->id . '-help';
        $html = '';
        $index = 0;
        foreach ($this->columns as $key => $column) {
            $headingId = $this->id . '-column-' . $key;
            $cards = '';
            foreach ($byColumn[$key] as $card) {
                $cards .= $this->renderCard($card, (string) $key, $help, ++$index);
            }
            $count = count($byColumn[$key]);
            $heading = Html::tag('h' . $this->headingLevel, [
                'class' => 'caelrik-board-column-title',
                'id' => $headingId,
            ], Html::tag('span', [], Html::escape($column['label'])) . ' '
                . $this->renderCount($count, $column['limit']));
            $html .= Html::tag('section', [
                'class' => 'caelrik-board-column',
                'aria-labelledby' => $headingId,
                'data-column' => $key,
            ], $heading . Html::tag('ul', [
                'class' => 'caelrik-board-cards list-unstyled',
                'data-column' => $key,
                'aria-labelledby' => $headingId,
            ], $cards) . $this->addCardButton((string) $key, $column['label']));
        }
        if ($this->columnUrl !== null) {
            $html .= Html::tag('div', ['class' => 'caelrik-board-new-column'], Html::tag('button', [
                'type' => 'button',
                'class' => 'btn btn-outline-secondary btn-sm caelrik-action-button caelrik-board-add-column',
                'popovertarget' => $this->id . '-new-column',
            ], Icon::beside(Icon::make('plus-lg'), Html::escape($this->labels['addColumn']))));
        }

        return Html::tag('div', array_merge($this->rootAttributes(['caelrik-board']), [
            'role' => 'region',
            'aria-label' => $this->label,
        ]), Html::tag('p', ['class' => 'visually-hidden', 'id' => $help], Html::escape($this->labels['help']))
            . Html::tag('div', ['class' => 'caelrik-board-columns'], $html)
            . $this->forms());
    }

    /**
     * The cards of a column, in order.
     *
     * @return list<array<string, mixed>>
     */
    private function cardsOf(string $column): array
    {
        return array_values(array_filter(
            $this->cards,
            fn (array $card): bool => Arr::toText(Arr::get($card, $this->columnField)) === $column,
        ));
    }

    private function addCardButton(string $key, string $label): string
    {
        if ($this->createUrl === null) {
            return '';
        }

        return Html::tag('button', [
            'type' => 'button',
            'class' => 'btn btn-sm caelrik-board-add-card',
            'popovertarget' => $this->id . '-add-' . $key,
        ], Icon::beside(Icon::make('plus-lg'), Html::tag('span', ['aria-hidden' => 'true'], Html::escape(
            $this->labels['addCard'],
        )) . Html::tag('span', ['class' => 'visually-hidden'], Html::escape(
            strtr($this->labels['addCardTo'], ['{column}' => $label]),
        ))));
    }

    /**
     * The Add a card form of each column and the Add a column form, in popovers: they work
     * without JavaScript.
     */
    private function forms(): string
    {
        $forms = '';
        if ($this->createUrl !== null) {
            foreach ($this->columns as $key => $column) {
                $popover = $this->id . '-add-' . $key;
                $fields = $this->input($popover, 'title', $this->labels['cardTitle'], [
                    'maxlength' => '200',
                    'autofocus' => true,
                ]);
                if ($this->descriptionField !== null) {
                    $fields .= $this->formField($popover, 'description', $this->labels['cardDescription'], Html::tag(
                        'textarea',
                        [
                            'class' => 'form-control form-control-sm',
                            'id' => $popover . '-description',
                            'name' => 'description',
                            'rows' => '3',
                            'maxlength' => '2000',
                        ],
                        '',
                    ));
                }
                $forms .= $this->popover(
                    $popover,
                    strtr($this->labels['addCardTo'], ['{column}' => $column['label']]),
                    'card',
                    $this->createUrl,
                    Html::tag('input', ['type' => 'hidden', 'name' => 'column', 'value' => (string) $key]) . $fields,
                    $this->labels['addCard'],
                );
            }
        }
        if ($this->columnUrl !== null) {
            $popover = $this->id . '-new-column';
            $forms .= $this->popover(
                $popover,
                $this->labels['addColumn'],
                'column',
                $this->columnUrl,
                $this->input($popover, 'name', $this->labels['columnName'], ['maxlength' => '100', 'autofocus' => true])
                . $this->formField($popover, 'limit', $this->labels['columnLimit'], Html::tag('input', [
                    'type' => 'number',
                    'class' => 'form-control form-control-sm',
                    'id' => $popover . '-limit',
                    'name' => 'limit',
                    'min' => '1',
                    'max' => '999999',
                    'step' => '1',
                    'inputmode' => 'numeric',
                    'aria-describedby' => $popover . '-limit-help',
                ]) . Html::tag(
                    'div',
                    ['class' => 'form-text', 'id' => $popover . '-limit-help'],
                    Html::escape($this->labels['columnLimitHelp']),
                )),
                $this->labels['addColumn'],
            );
        }

        return $forms === '' ? '' : Html::tag('div', ['class' => 'caelrik-board-forms'], $forms);
    }

    private function popover(
        string $id,
        string $title,
        string $kind,
        string $action,
        string $fields,
        string $submit,
    ): string {
        $token = $this->csrfToken === null ? '' : Html::tag('input', [
            'type' => 'hidden',
            'name' => $this->csrfField,
            'value' => $this->csrfToken,
        ]);

        return Html::tag('div', [
            'id' => $id,
            'class' => 'caelrik-board-form',
            'popover' => true,
            'role' => 'dialog',
            'aria-labelledby' => $id . '-heading',
        ], Html::tag('p', ['class' => 'caelrik-board-form-title', 'id' => $id . '-heading'], Html::escape($title))
            . Html::tag('form', [
                'action' => $action,
                'method' => 'post',
                'data-caelrik-board-add' => $kind,
            ], $token . $fields
                . Html::tag('p', [
                    'class' => 'caelrik-board-form-error small mb-2',
                    'id' => $id . '-error',
                    'data-caelrik-board-error' => true,
                    'hidden' => true,
                ], '')
                . Html::tag(
                    'button',
                    ['type' => 'submit', 'class' => 'btn btn-primary btn-sm'],
                    Html::escape($submit),
                )));
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function input(string $form, string $name, string $label, array $extra = []): string
    {
        return $this->formField($form, $name, $label, Html::tag('input', array_merge([
            'type' => 'text',
            'class' => 'form-control form-control-sm',
            'id' => $form . '-' . $name,
            'name' => $name,
            'required' => true,
            'autocomplete' => 'off',
        ], $extra)));
    }

    private function formField(string $form, string $name, string $label, string $control): string
    {
        return Html::tag('div', ['class' => 'mb-2'], Html::tag(
            'label',
            ['class' => 'form-label small mb-1', 'for' => $form . '-' . $name],
            Html::escape($label),
        ) . $control);
    }

    /**
     * The count in a column's heading: "3 cards", or "3 of 5 cards" with a limit.
     */
    private function renderCount(int $count, ?int $limit): string
    {
        $text = match (true) {
            $limit !== null => strtr(
                $this->labels['countLimit'],
                ['{count}' => (string) $count, '{limit}' => (string) $limit],
            ),
            $count === 1 => $this->labels['countOne'],
            default => strtr($this->labels['count'], ['{count}' => (string) $count]),
        };
        $short = $limit === null ? (string) $count : $count . '/' . $limit;

        return Html::tag('span', ['class' => 'caelrik-board-count', 'data-caelrik-board-count' => true], Html::tag(
            'span',
            ['class' => 'badge rounded-pill text-bg-secondary', 'aria-hidden' => 'true'],
            Html::escape($short),
        ) . Html::tag('span', ['class' => 'visually-hidden'], Html::escape($text)));
    }

    /**
     * A card: its title (a link with link()), description and meta, and its Move form. The
     * same markup as taskboard.js writes for a card it moves.
     *
     * @param array<string, mixed> $card
     */
    private function renderCard(array $card, string $column, string $help, int $index): string
    {
        $text = static fn (?string $field): string => $field === null ? '' : Arr::toText(Arr::get($card, $field));
        $title = $text($this->titleField);
        $heading = Html::escape($title);
        if ($this->linkTemplate !== null) {
            $heading = Html::tag('a', ['href' => self::fill($this->linkTemplate, $card)], $heading);
        }
        $body = Html::tag('h' . ($this->headingLevel + 1), ['class' => 'caelrik-board-card-title'], $heading);
        if ($text($this->descriptionField) !== '') {
            $description = Html::escape($text($this->descriptionField));
            $body .= Html::tag('p', ['class' => 'caelrik-board-card-description'], $description);
        }
        $meta = '';
        foreach ($this->metaFields as $field) {
            if ($text($field) !== '') {
                $meta .= Html::tag('span', [], Html::escape($text($field)));
            }
        }
        if ($meta !== '') {
            $body .= Html::tag('p', ['class' => 'caelrik-board-card-meta'], $meta);
        }

        return Html::tag('li', [
            'class' => 'caelrik-board-card',
            'data-id' => $text($this->idField),
            'tabindex' => '0',
            'aria-describedby' => $this->moveUrl === null ? null : $help,
        ], $body . $this->renderMove($card, $column, $title, $index));
    }

    /**
     * @param array<string, mixed> $card
     */
    private function renderMove(array $card, string $column, string $title, int $index): string
    {
        if ($this->moveUrl === null) {
            return '';
        }
        $fields = $this->moveMethod === 'POST'
            ? ''
            : Html::tag('input', ['type' => 'hidden', 'name' => '_method', 'value' => $this->moveMethod]);
        if ($this->csrfToken !== null) {
            $token = ['type' => 'hidden', 'name' => $this->csrfField, 'value' => $this->csrfToken];
            $fields .= Html::tag('input', $token);
        }
        $options = '';
        foreach ($this->columns as $key => $definition) {
            $options .= Html::tag('option', [
                'value' => (string) $key,
                'selected' => (string) $key === $column,
            ], Html::escape($definition['label']));
        }
        $id = $this->id . '-move-' . $index;

        return Html::tag('form', [
            'class' => 'caelrik-board-move',
            'method' => 'post',
            'action' => self::fill($this->moveUrl, $card),
        ], $fields
            . Html::tag('label', ['class' => 'visually-hidden', 'for' => $id], Html::escape(
                strtr($this->labels['moveTo'], ['{card}' => $title]),
            ))
            . Html::tag('div', ['class' => 'input-group input-group-sm'], Html::tag('select', [
                'id' => $id,
                'name' => 'column',
                'class' => 'form-select form-select-sm',
            ], $options) . Html::tag(
                'button',
                ['type' => 'submit', 'class' => 'btn btn-outline-secondary caelrik-action-button'],
                Html::escape($this->labels['move']),
            )));
    }

    private static function field(string $field): string
    {
        if (!DataRequest::isValidField($field)) {
            throw new InvalidArgumentException(sprintf('Invalid field "%s".', $field));
        }

        return $field;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fill(string $template, array $row): string
    {
        return (string) preg_replace_callback(
            '/\{([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?)\}/',
            static fn (array $match): string => rawurlencode(Arr::toText(Arr::get($row, $match[1]))),
            $template,
        );
    }
}
