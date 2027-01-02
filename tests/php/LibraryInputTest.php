<?php

/**
 * Tests of what is read from the address and the fields of the library.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\LibraryFilter;
use Daries\Radio\Library\TimeCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LibraryInputTest extends TestCase
{
    public function testTheFilterTakesOnlyWhatItKnows(): void
    {
        $values = ['q' => '  waves ', 'type' => 'ad', 'state' => 'gone', 'page' => '-3'];
        $filter = LibraryFilter::read(static fn(string $key): string => $values[$key] ?? '');

        self::assertSame(['waves', 'ad', '', 1, 0], [$filter->search, $filter->type, $filter->state, $filter->page, $filter->offset()]);
        self::assertSame(['q' => 'waves', 'type' => 'ad', 'page' => 2], $filter->query(2));
        self::assertSame([1, 1, 2], [$filter->pages(0), $filter->pages(50), $filter->pages(51)]);
    }

    public function testTheCategoryOfTheFilterHasToBeAnId(): void
    {
        $read = static fn(string $category): LibraryFilter => LibraryFilter::read(
            static fn(string $key): string => $key === 'category' ? $category : '',
        );

        self::assertSame('', $read('../keys')->category);
        self::assertSame(['category' => 'c47849ce-86aa-4b06-b5e0-0bd315d84cfb'], $read('C47849CE-86AA-4B06-B5E0-0BD315D84CFB')->query(1));
    }

    /** @return iterable<string, array{string, ?int}> */
    public static function positions(): iterable
    {
        yield 'seconds' => ['7', 7000];
        yield 'with a fraction' => ['7,5', 7500];
        yield 'minutes' => ['3:05.25', 185250];
        yield 'many minutes' => ['90:00', 5400000];
        yield 'hours' => ['1:02:03', 3723000];
        yield 'too many seconds' => ['1:60', null];
        yield 'too many minutes' => ['1:60:00', null];
        yield 'negative' => ['-1', null];
        yield 'words' => ['soon', null];
        yield 'nothing' => ['', null];
    }

    #[DataProvider('positions')]
    public function testAPositionIsRead(string $text, ?int $milliseconds): void
    {
        self::assertSame($milliseconds, TimeCode::parse($text));
    }

    public function testAPositionIsWritten(): void
    {
        self::assertSame(['0:00,0', '3:05,3', '90:00', '1:00,0'], [
            TimeCode::format(0), TimeCode::format(185250), TimeCode::format(5400000, tenths: false), TimeCode::format(59960),
        ]);
    }

    public function testASumIsNamedInUnits(): void
    {
        // The same samples as in the test of the script.
        self::assertSame([
            ['s' => 0], ['m' => 1, 's' => 22], ['m' => 59, 's' => 59], ['h' => 1], ['d' => 1], ['d' => 1, 'h' => 2],
            ['w' => 1], ['w' => 1, 'd' => 2], ['w' => 4, 'd' => 1], ['mo' => 1], ['mo' => 2, 'w' => 1],
        ], array_map(
            static fn(int $seconds): array => TimeCode::total($seconds * 1000),
            [0, 82, 3599, 3600, 86400, 93784, 604800, 788400, 2591999, 2592000, 5875200],
        ));
    }
}
