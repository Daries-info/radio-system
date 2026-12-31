<?php

/**
 * Writes the history of a stream as CSV.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use DateTimeImmutable;
use RuntimeException;

/** Everything which was on air, jingles and ads too, the newest first. */
final readonly class HistoryExport
{
    private const int PAGE = 500;

    public function __construct(private HistoryApi $api) {}

    /**
     * Times are written in the time zone of $from.
     *
     * @param resource $file
     * @param list<string> $header titles of the columns
     * @param array<string, string> $names texts for the sources and media types
     * @throws TonveilException
     */
    public function write($file, string $stream, DateTimeImmutable $from, DateTimeImmutable $to, array $header, array $names): void
    {
        // Spreadsheets need the mark to read UTF-8.
        fwrite($file, "\u{FEFF}");
        $this->row($file, $header);
        $seen = [];
        do {
            $entries = $this->api->entries($stream, $from, $to, self::PAGE);
            $page = [];
            foreach ($entries as $entry) {
                $key = \sprintf('%d|%s', $entry->id, $entry->startedAt->format('U.u'));
                $page[$key] = true;
                if (isset($seen[$key])) {
                    continue;
                }
                $this->row($file, [
                    $entry->startedAt->setTimezone($from->getTimezone())->format('Y-m-d H:i:s'),
                    $this->duration($entry->playedMs),
                    $entry->artist,
                    $entry->title,
                    $names[$entry->source] ?? $entry->source,
                    $names[$entry->mediaType] ?? $entry->mediaType,
                    $entry->djName,
                ]);
            }
            $seen = $page;
            $more = count($entries) === self::PAGE;
            if ($more) {
                // "to" is not included, the oldest entry is read again.
                $next = $entries[self::PAGE - 1]->startedAt->modify('+1 usec');
                $more = $next < $to;
                $to = $next;
            }
        } while ($more);
    }

    /** Empty while the title is running. */
    private function duration(int $milliseconds): string
    {
        $seconds = intdiv($milliseconds + 500, 1000);

        return $milliseconds > 0 ? \sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60) : '';
    }

    /**
     * @param resource $file
     * @param list<string> $cells
     */
    private function row($file, array $cells): void
    {
        // DJs choose their titles: none may be read as a formula.
        $safe = array_map(
            static fn(string $cell): string => $cell !== '' && str_contains("=+-@\t\r", $cell[0]) ? \sprintf("'%s", $cell) : $cell,
            $cells,
        );
        if (fputcsv($file, $safe, ';', '"', '') === false) {
            throw new RuntimeException('The export cannot be written.');
        }
    }
}
