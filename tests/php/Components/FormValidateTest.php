<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Components;

use Caelrik\Ui\Components\Form;
use Caelrik\Ui\Components\Form\Field;
use Caelrik\Ui\Components\Form\Repeater;
use Caelrik\Ui\Components\Form\Section;
use PHPUnit\Framework\TestCase;

/**
 * Form::validate(): the form's own rules, checked on the server as the browser checks them.
 */
final class FormValidateTest extends TestCase
{
    public function testValidInputHasNoErrors(): void
    {
        $form = Form::make('signup')->add(
            Field::text('name')->required()->maxLength(20),
            Field::email('email')->required(),
            Field::number('age')->min(18)->max(120),
            Field::checkbox('terms')->required(),
        );

        self::assertSame([], $form->validate(['name' => 'Ada', 'email' => 'ada@example.com', 'age' => '36', 'terms' => '1']));
    }

    public function testRequiredFieldsInOrderWithTheBrowsersMessages(): void
    {
        $form = Form::make('signup')->add(
            Field::text('name')->required(),
            Field::email('email')->required(),
            Field::text('nickname'),
            Field::checkbox('terms')->required(),
        );

        self::assertSame([
            'name' => 'This field is required.',
            'email' => 'This field is required.',
            'terms' => 'This field is required.',
        ], $form->validate(['name' => '   ', 'terms' => '0']));
    }

    public function testTypesAndRulesOfOneValue(): void
    {
        $form = Form::make()->add(
            Field::email('email'),
            Field::input('url', 'site'),
            Field::number('count')->min(1)->max(10)->step(2),
            Field::text('code')->minLength(3)->maxLength(5)->pattern('[A-Z]+'),
            Field::date('day')->min('2026-01-01'),
            Field::time('at')->max('17:00'),
            Field::color('tint'),
        );

        self::assertSame([
            'email' => 'Enter an e-mail address, such as name@example.com.',
            'site' => 'Enter a web address, such as https://example.com.',
            'count' => 'Enter a number.',
            'code' => 'Enter at least 3 characters.',
            'day' => 'Enter 2026-01-01 or more.',
            'at' => 'Enter 17:00 or less.',
            'tint' => 'Enter a complete, valid value.',
        ], $form->validate([
            'email' => 'ada@',
            'site' => 'example.com',
            'count' => 'ten',
            'code' => 'AB',
            'day' => '2025-12-31',
            'at' => '17:00:01',
            'tint' => 'red',
        ]));

        self::assertSame([
            'count' => 'Enter a value in steps of 2.',
            'code' => 'Enter a value in the format asked for.',
            'day' => 'Enter a complete, valid value.',
        ], $form->validate(['count' => '4', 'code' => 'abc', 'day' => '2026-1-2', 'at' => '17:00', 'site' => 'mailto:a@b.c']));
        self::assertSame(['count' => 'Enter 10 or less.'], $form->validate(['count' => '11']));
        self::assertSame(['code' => 'Enter at most 5 characters.'], $form->validate(['code' => 'ABCDEF']));
        self::assertSame(['site' => 'Enter a web address, such as https://example.com.'], $form->validate(['site' => 'https://']));
    }

    public function testStepCountsFromMin(): void
    {
        $form = Form::make()->add(Field::number('price')->min(0.5)->step(0.25));

        self::assertSame([], $form->validate(['price' => '1.25']));
        self::assertSame(['price' => 'Enter a value in steps of 0.25.'], $form->validate(['price' => '1.3']));
    }

    public function testATextAreaCountsALineBreakOnce(): void
    {
        $form = Form::make()->add(Field::textarea('note')->maxLength(3));

        self::assertSame([], $form->validate(['note' => "a\r\nb"]));
        self::assertSame(['note' => 'Enter at most 3 characters.'], $form->validate(['note' => "ab\r\nc"]));
    }

    public function testEqualToComparesWithTheOtherField(): void
    {
        $form = Form::make()->add(
            Field::password('password')->required(),
            Field::password('password_confirmation')->equalTo('password'),
        );

        self::assertSame([], $form->validate(['password' => 'secret', 'password_confirmation' => 'secret']));
        self::assertSame(
            ['password_confirmation' => 'This does not match.'],
            $form->validate(['password' => 'secret', 'password_confirmation' => 'Secret']),
        );
    }

    public function testChoicesMustBeTheFieldsOwn(): void
    {
        $form = Form::make()->add(
            Field::select('country', ['fr' => 'France', 'ca' => 'Canada']),
            Field::radio('size', ['s' => 'Small', 'm' => 'Medium']),
            Field::checkboxes('days', [1 => 'Monday', 2 => 'Tuesday']),
            Field::select('langs', ['en' => 'English', 'fr' => 'French'])->multiple(),
        );

        self::assertSame([], $form->validate(['country' => 'ca', 'size' => 's', 'days' => ['1', '2'], 'langs' => ['fr']]));
        self::assertSame([
            'country' => 'Choose one of the options.',
            'size' => 'Choose one of the options.',
            'days' => 'Choose one of the options.',
            'langs' => 'Choose one of the options.',
        ], $form->validate(['country' => 'us', 'size' => 'xl', 'days' => ['1', '9'], 'langs' => ['de']]));
    }

    public function testAValueOfTheWrongShapeIsRefused(): void
    {
        $form = Form::make()->add(
            Field::text('name'),
            Field::select('country', ['fr' => 'France']),
            Field::checkboxes('days', [1 => 'Monday']),
        );

        self::assertSame([
            'name' => 'Enter a complete, valid value.',
            'country' => 'Enter a complete, valid value.',
            'days' => 'Enter a complete, valid value.',
        ], $form->validate(['name' => ['a'], 'country' => ['fr'], 'days' => [['1']]]));
    }

    public function testRequiredGroupsAndTheNumberOfTags(): void
    {
        $form = Form::make()->add(
            Field::checkboxes('days', [1 => 'Monday', 2 => 'Tuesday'])->required(),
            Field::radio('size', ['s' => 'Small'])->required(),
            Field::tags('skills', ['php'])->minTags(2)->maxTags(3),
        );

        self::assertSame([
            'days' => 'This field is required.',
            'size' => 'This field is required.',
            'skills' => 'Choose at least 2.',
        ], $form->validate(['skills' => ['php']]));
        // Tags are typed by the user: any value.
        self::assertSame(
            ['skills' => 'Choose at most 3.'],
            $form->validate(['days' => ['1'], 'size' => 's', 'skills' => ['a', 'b', 'c', 'd']]),
        );
        self::assertSame([], $form->validate(['days' => ['2'], 'size' => 's', 'skills' => ['rust', 'go']]));
    }

    public function testRatingAndOtp(): void
    {
        $form = Form::make()->add(
            Field::rating('stars')->stars(5),
            Field::otp('code')->required()->codeLength(4),
        );

        self::assertSame([], $form->validate(['stars' => '', 'code' => '1234']));
        self::assertSame(
            ['stars' => 'Choose one of the options.', 'code' => 'Enter the 4-digit code.'],
            $form->validate(['stars' => '6', 'code' => '12a4']),
        );
        self::assertSame(['code' => 'Enter the 4-digit code.'], $form->validate(['code' => '']));
    }

    public function testADateRangeChecksEachEndAndTheirOrder(): void
    {
        $form = Form::make()->add(Field::dateRange('stay')->required()->min('2026-01-01'));

        self::assertSame([], $form->validate(['stay' => ['start' => '2026-03-01', 'end' => '2026-03-04']]));
        self::assertSame(
            ['stay.end' => 'This must be on or after the start.'],
            $form->validate(['stay' => ['start' => '2026-03-04', 'end' => '2026-03-01']]),
        );
        self::assertSame(
            ['stay.start' => 'Enter 2026-01-01 or more.', 'stay.end' => 'This field is required.'],
            $form->validate(['stay' => ['start' => '2025-12-01']]),
        );
    }

    public function testAKeyValueListNeedsAKeyForEachValueAndEachKeyOnce(): void
    {
        $form = Form::make()->add(Field::keyValue('headers')->required()->maxLength(10));

        self::assertSame([], $form->validate(['headers' => [['key' => 'Accept', 'value' => 'json']]]));
        self::assertSame(['headers.0.key' => 'Enter a key for this value.'], $form->validate(['headers' => []]));
        self::assertSame([
            'headers.1.key' => 'Enter a key for this value.',
            'headers.2.key' => 'This key is already used.',
            'headers.3.value' => 'Enter at most 10 characters.',
        ], $form->validate(['headers' => [
            ['key' => 'Accept', 'value' => 'json'],
            ['key' => ' ', 'value' => 'orphan'],
            ['key' => ' Accept ', 'value' => 'again'],
            ['key' => 'Host', 'value' => 'a-very-long-host'],
        ]]));
    }

    public function testASignatureIsATypedNameOrAPng(): void
    {
        $form = Form::make()->add(Field::signature('signature')->required());
        $png = 'data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\n" . 'image');

        self::assertSame([], $form->validate(['signature' => 'Ada Lovelace']));
        self::assertSame([], $form->validate(['signature' => $png]));
        self::assertSame(['signature' => 'Draw or type your signature.'], $form->validate(['signature' => '']));
        self::assertSame(
            ['signature' => 'Draw or type your signature.'],
            $form->validate(['signature' => 'data:image/png;base64,bm90IGEgcG5n']),
        );
    }

    public function testNestedNamesSectionsAndRepeaters(): void
    {
        $form = Form::make()->add(
            Section::make('Address')->add(Field::text('address[city]')->required()),
            Repeater::make('lines')->min(1)->max(2)->schema(
                Field::text('product')->required(),
                Field::number('qty')->min(1),
            ),
        );

        self::assertSame([
            'address.city' => 'This field is required.',
            'lines' => 'Add at least 1.',
        ], $form->validate([]));
        self::assertSame([
            'lines.0.qty' => 'Enter 1 or more.',
            'lines.3.product' => 'This field is required.',
        ], $form->validate([
            'address' => ['city' => 'Paris'],
            'lines' => [['product' => 'Pen', 'qty' => '0'], 3 => ['qty' => '2']],
        ]));
        self::assertSame(['lines' => 'Keep at most 2.'], $form->validate([
            'address' => ['city' => 'Paris'],
            'lines' => [['product' => 'A'], ['product' => 'B'], ['product' => 'C']],
        ]));
    }

    public function testMessagesComeFromTheFieldThenTheFormsLabels(): void
    {
        $form = Form::make()
            ->labels(['required' => 'Ce champ est obligatoire.', 'minLength' => 'Au moins %s caractères.'])
            ->add(
                Field::text('name')->required(),
                Field::text('code')->minLength(4),
                Field::email('email')->required()->message('Votre e-mail, s\'il vous plaît.'),
            );

        self::assertSame([
            'name' => 'Ce champ est obligatoire.',
            'code' => 'Au moins 4 caractères.',
            'email' => 'Votre e-mail, s\'il vous plaît.',
        ], $form->validate(['code' => 'abc', 'email' => 'nope']));
    }

    public function testDisabledHiddenAndFileFieldsAreLeftOut(): void
    {
        $form = Form::make()->add(
            Field::text('locked')->required()->attribute('disabled'),
            Field::hidden('id', 5),
            Field::file('photo')->required(),
        );

        self::assertSame([], $form->validate([]));
    }

    public function testTheErrorsGoBackToTheForm(): void
    {
        $form = Form::make('stay')->add(Field::dateRange('stay')->required());
        $input = ['stay' => ['start' => '2026-03-04', 'end' => '2026-03-01']];

        $html = $form->errors($form->validate($input))->values($input)->render();

        self::assertStringContainsString('This must be on or after the start.', $html);
        self::assertStringContainsString('value="2026-03-04"', $html);
    }
}
