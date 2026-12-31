<?php

/**
 * Copies the history of streams to the played titles of their stations.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use Daries\Radio\Source\NowPlaying;
use Daries\Radio\Station\Station;
use Daries\Radio\Tonveil\HistoryApi;
use Daries\Radio\Tonveil\HistoryEntry;
use Daries\Radio\Tonveil\TonveilException;
use DateTimeImmutable;
use Forenkern\Database\Connection;
use PDOException;

/** Tonveil tells the newest entries first, so gaps are closed window by window. */
final readonly class TonveilHistory
{
    /** Seconds of one window. */
    private const int WINDOW = 21_600;

    /** Windows of one run, so that a long gap takes a few runs. */
    private const int MAX_WINDOWS = 40;

    /** Read again by the next run: the clocks of the servers may differ. */
    private const int OVERLAP = 600;

    private const int PAGE = 500;

    public function __construct(private Connection $db) {}

    /** @param list<HistoryEntry> $entries the newest first */
    public function save(Station $station, array $entries, int $now): void
    {
        $history = new History($this->db);
        foreach (array_reverse($entries) as $entry) {
            // Old entries of inserts may have no type, they can be jingles or ads.
            if ($entry->source === 'insert' && $entry->mediaType === '') {
                continue;
            }
            // A DJ without a title is listed with their name or the one of the stream.
            if ($entry->source === 'dj' && in_array($entry->title, ['', $entry->djName, $station->streamName], true)) {
                continue;
            }
            $playing = NowPlaying::from(true, $entry->artist, $entry->title, null);
            $key = [$station->id, $entry->id, $entry->startedAt->getTimestamp()];
            if ($playing->title === '' || $this->db->value('SELECT id FROM {radio_plays} WHERE station_id = ? AND remote_id = ? AND started_at = ?', $key) !== null) {
                continue;
            }
            $song = $history->song($playing->artist, $playing->title, $now);
            try {
                $this->db->insert('radio_plays', ['station_id' => $key[0], 'song_id' => $song, 'started_at' => $key[2], 'remote_id' => $key[1]]);
            } catch (PDOException) {
                // Another request was faster.
            }
        }
    }

    /**
     * Reads what is new since the last run. A new station starts as far back as its history
     * reaches, never further than the titles are kept.
     *
     * @throws TonveilException
     */
    public function catchUp(HistoryApi $api, Station $station, int $now, int $keepDays): void
    {
        $until = (int)$this->db->value('SELECT history_until FROM {radio_stations} WHERE id = ?', [$station->id]);
        $cursor = max($until > 0 ? $until : $now - $station->historyDays * 86400, $now - $keepDays * 86400);
        for ($window = 0; $window < self::MAX_WINDOWS; $window++) {
            $last = $cursor + self::WINDOW >= $now;
            // The last window is open to the future, for a server whose clock is ahead.
            $end = $last ? $now + 3600 : $cursor + self::WINDOW;
            $this->window($api, $station, $cursor, $end, $now);
            $done = $last ? max($cursor, $now - self::OVERLAP) : $end;
            // Not through Stations: that would count as a change of the station.
            $this->db->update('radio_stations', ['history_until' => $done], ['id' => $station->id]);
            if ($last) {
                return;
            }
            $cursor = $end;
        }
    }

    /** @throws TonveilException */
    private function window(HistoryApi $api, Station $station, int $from, int $end, int $now): void
    {
        $start = new DateTimeImmutable('@' . $from);
        $to = new DateTimeImmutable('@' . $end);
        do {
            $entries = $api->entries((string)$station->streamId, $start, $to, self::PAGE, HistoryApi::NOT_PUBLIC);
            $this->save($station, $entries, $now);
            $more = count($entries) === self::PAGE;
            if ($more) {
                // "to" is not included, the oldest entry is read again.
                $next = $entries[self::PAGE - 1]->startedAt->modify('+1 usec');
                $more = $next < $to;
                $to = $next;
            }
        } while ($more);
    }
}
