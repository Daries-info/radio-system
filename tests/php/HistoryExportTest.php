<?php

/**
 * Tests of the CSV export of the history, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\HistoryApi;
use Daries\Radio\Tonveil\HistoryExport;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('curl')]
final class HistoryExportTest extends TonveilTestCase
{
    public function testEveryEntryWithTheTimesOfTheStream(): void
    {
        $this->tell([
            $this->entry(2, '2026-07-01T10:00:00Z', 'Band', 'Song', 'music', 3_725_400),
            $this->entry(1, '2026-07-01T09:00:00Z', 'Station', 'Jingle', 'jingle', 0),
        ]);

        self::assertSame([
            ['Start', 'Length', 'A', 'T', 'S', 'M', 'D'],
            ['2026-07-01 12:00:00', '1:02:05', 'Band', 'Song', 'AutoDJ', 'Music', ''],
            ['2026-07-01 11:00:00', '', 'Station', 'Jingle', 'AutoDJ', 'jingle', ''],
        ], $this->rows());
    }

    public function testNoCellIsReadAsAFormula(): void
    {
        $this->tell([$this->entry(1, '2026-07-01T10:00:00Z', '=cmd', '@SUM(1;2) "x"', 'music', 1000, dj: '-1+1')]);

        $row = $this->rows()[1];

        self::assertSame(["'=cmd", "'@SUM(1;2) \"x\"", "'-1+1"], [$row[2], $row[3], $row[6]]);
    }

    public function testAllPagesAndNothingTwice(): void
    {
        $start = strtotime('2026-07-01T00:00:00Z');
        $this->tell(array_map(
            fn(int $number): array => $this->entry($number, gmdate('Y-m-d\TH:i:s\Z', $start + $number * 60), 'Band', (string)$number, 'music', 1000),
            range(1100, 1),
        ));

        $rows = $this->rows();

        self::assertCount(1101, $rows);
        self::assertSame(array_map(strval(...), range(1100, 1)), array_column(array_slice($rows, 1), 3));
    }

    /** @return list<list<string>> */
    private function rows(): array
    {
        $file = fopen('php://memory', 'w+') ?: self::fail('No memory');
        $zone = new DateTimeZone('Europe/Berlin');
        new HistoryExport(new HistoryApi($this->clients()->for($this->server)))->write(
            $file,
            self::STREAM,
            new DateTimeImmutable('2026-07-01', $zone),
            new DateTimeImmutable('2026-07-03', $zone),
            ['Start', 'Length', 'A', 'T', 'S', 'M', 'D'],
            ['autodj' => 'AutoDJ', 'music' => 'Music'],
        );
        rewind($file);
        self::assertSame("\u{FEFF}", fread($file, 3));
        $rows = [];
        while (($row = fgetcsv($file, null, ';', '"', '')) !== false) {
            $rows[] = array_map(strval(...), $row);
        }

        return $rows;
    }

    /** @param list<array<string, mixed>> $history */
    private function tell(array $history): void
    {
        $this->fake->set(['streams' => [self::STREAM => $this->stream()], 'history' => [self::STREAM => $history]]);
    }

    /** @return array<string, mixed> */
    private function entry(int $id, string $start, string $artist, string $title, string $type, int $played, string $dj = ''): array
    {
        return [
            'id' => $id, 'source' => 'autodj', 'media_type' => $type, 'artist' => $artist, 'title' => $title,
            'dj_name' => $dj, 'started_at' => $start, 'played_ms' => $played,
        ];
    }
}
