<?php

/**
 * The stored status of the stations and the right to ask their servers.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use Daries\Radio\Source\NowPlaying;
use Daries\Radio\Source\SourceError;
use Forenkern\Database\Connection;
use PDOException;

/**
 * Whoever wants to ask a server reserves the station first, so that any number of visitors
 * cause one request per interval. Only the holder of the reservation may write the result.
 */
final readonly class StatusStore
{
    /** Seconds between two requests to a server. */
    private const int INTERVAL = 10;

    /** The interval grows up to this while a server fails. */
    private const int MAX_INTERVAL = 60;

    /** Older news are not shown. */
    private const int STALE = 300;

    private History $history;

    public function __construct(private Connection $db)
    {
        $this->history = new History($db);
    }

    /** The reservation, or null if the station is not due. */
    public function reserve(int $station, int $now): ?string
    {
        $this->create($station);
        $claim = bin2hex(random_bytes(16));
        $reserved = $this->db->query(
            'UPDATE {radio_status} SET claim = ?, checked_at = ?, next_check_at = ? WHERE station_id = ? AND next_check_at <= ?',
            [$claim, $now, $now + self::INTERVAL, $station, $now],
        )->rowCount() === 1;

        return $reserved ? $claim : null;
    }

    /** @param bool $record whether the title goes into the history */
    public function succeeded(int $station, string $claim, NowPlaying $playing, int $now, bool $record = true): void
    {
        $song = $playing->online && $playing->title !== '' ? $this->history->song($playing->artist, $playing->title, $now) : null;
        $this->db->transaction(function () use ($station, $claim, $playing, $song, $now, $record): void {
            // Clearing the claim always changes the row: MariaDB counts changed rows only.
            $written = $this->db->query(
                'UPDATE {radio_status} SET claim = ?, online = ?, song_id = ?, listeners = ?, dj_id = ?, dj_name = ?, seen_at = ?, failures = 0, error = ?, next_check_at = ? WHERE station_id = ? AND claim = ?',
                [
                    '', $playing->online, $song, $playing->online ? $playing->listeners : null,
                    mb_substr($playing->djId, 0, 36), mb_substr($playing->djName, 0, 100),
                    $now, '', $now + self::INTERVAL, $station, $claim,
                ],
            )->rowCount() === 1;
            if ($written && $record && $song !== null) {
                $this->history->play($station, $song, $now);
            }
        });
    }

    public function failed(int $station, string $claim, SourceError $error, int $now): void
    {
        $failures = (int)$this->db->value('SELECT failures FROM {radio_status} WHERE station_id = ?', [$station]) + 1;
        $this->db->query(
            'UPDATE {radio_status} SET claim = ?, failures = ?, error = ?, next_check_at = ? WHERE station_id = ? AND claim = ?',
            ['', $failures, $error->value, $now + min(self::MAX_INTERVAL, self::INTERVAL * $failures), $station, $claim],
        );
    }

    public function read(int $station, int $now): Status
    {
        $row = $this->db->row(
            'SELECT st.*, s.artist, s.title FROM {radio_status} st LEFT JOIN {radio_songs} s ON s.id = st.song_id WHERE st.station_id = ?',
            [$station],
        );
        if ($row === null) {
            return new Status();
        }
        $online = (int)$row['seen_at'] > $now - self::STALE ? (bool)$row['online'] : null;
        $listeners = $online === true && $row['listeners'] !== null ? (int)$row['listeners'] : null;

        return new Status(
            $online,
            $online === true ? (string)$row['artist'] : '',
            $online === true ? (string)$row['title'] : '',
            $listeners,
            (int)$row['checked_at'],
            (int)$row['seen_at'],
            SourceError::tryFrom((string)$row['error']),
            $online === true && $row['song_id'] !== null ? (int)$row['song_id'] : null,
            $online === true ? (string)$row['dj_id'] : '',
            $online === true ? (string)$row['dj_name'] : '',
        );
    }

    /** After a change of the settings the old status says nothing. */
    public function forget(int $station): void
    {
        $this->db->delete('radio_status', ['station_id' => $station]);
    }

    private function create(int $station): void
    {
        if ($this->db->value('SELECT station_id FROM {radio_status} WHERE station_id = ?', [$station]) !== null) {
            return;
        }
        try {
            $this->db->insert('radio_status', ['station_id' => $station]);
        } catch (PDOException) {
            // Another request was faster, or the station is gone.
        }
    }
}
