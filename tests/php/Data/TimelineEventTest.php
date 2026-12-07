<?php

declare(strict_types=1);

namespace Caelrik\Ui\Tests\Data;

use Caelrik\Ui\Data\TimelineEvent;
use Caelrik\Ui\Support\Html;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimelineEventTest extends TestCase
{
    public function testAnEventAsALiveTimelineReadsIt(): void
    {
        $event = new TimelineEvent(
            'Shipped',
            new DateTimeImmutable('2026-11-03T08:00:00+00:00'),
            'By post <fast>.',
            color: 'success',
            url: '/track/1',
            current: true,
            key: 'shipped',
        );

        self::assertSame([
            'title' => 'Shipped',
            'key' => 'shipped',
            'time' => 'Nov 3, 2026',
            'datetime' => '2026-11-03T08:00:00+00:00',
            'content' => 'By post <fast>.',
            'color' => 'success',
            'url' => '/track/1',
            'current' => true,
        ], $event->toArray());
        self::assertSame(
            'data: {"title":"Shipped","key":"shipped","time":"Nov 3, 2026","datetime":"2026-11-03T08:00:00+00:00",'
            . '"content":"By post <fast>.","color":"success","url":"/track/1","current":true}' . "\n\n",
            $event->toEvent(),
        );
    }

    public function testHtmlContentAndIconsAreSentAsHtml(): void
    {
        $data = (new TimelineEvent('Signed', 'Today', Html::raw('<p>By <b>Ada</b></p>'), icon: 'pen'))->toArray();

        self::assertSame('<p>By <b>Ada</b></p>', $data['html']);
        self::assertArrayNotHasKey('content', $data);
        self::assertIsString($data['icon']);
        self::assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg"', $data['icon']);
        self::assertStringContainsString('aria-hidden="true"', $data['icon']);
    }

    public function testAnUnsafeLinkIsDropped(): void
    {
        self::assertArrayNotHasKey('url', (new TimelineEvent('A', url: 'javascript:alert(1)'))->toArray());
    }

    /**
     * @return iterable<string, array{0: callable(): TimelineEvent, 1: string}>
     */
    public static function wrongEvents(): iterable
    {
        yield 'no title' => [static fn (): TimelineEvent => new TimelineEvent(' '), 'needs a title'];
        yield 'unknown color' => [static fn (): TimelineEvent => new TimelineEvent('A', color: 'pink'), 'Unknown'];
        yield 'marker and icon' => [
            static fn (): TimelineEvent => new TimelineEvent('A', marker: '1', icon: 'truck'),
            'not both',
        ];
        yield 'empty key' => [static fn (): TimelineEvent => new TimelineEvent('A', key: ''), 'empty key'];
    }

    #[DataProvider('wrongEvents')]
    public function testAWrongEventIsRefused(callable $make, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $make();
    }
}
