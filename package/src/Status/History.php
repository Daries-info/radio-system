<?php

/**
 * Songs, played titles and numbers of listeners.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use Forenkern\Database\Connection;
use PDOException;

final readonly class History
{
    /** Setting: days to keep the played titles. */
    public const string KEEP_PLAYS = 'daries.radio-system.keep_history';

    /** Setting: days to keep the numbers of listeners. */
    public const string KEEP_LISTENERS = 'daries.radio-system.keep_listeners';

    /** The most titles which are read at once, far more than a day has. */
    private const int MAX_PLAYS = 1500;

    public function __construct(private Connection $db) {}

    /** Id of the song, which is stored once whatever its spelling in upper and lower case. */
    public function song(string $artist, string $title, int $now): int
    {
        // The line break keeps "ab" + "c" apart from "a" + "bc", cleaned texts have none.
        $hash = hash('xxh128', \sprintf("%s\n%s", mb_strtolower($artist), mb_strtolower($title)));
        $id = $this->findSong($hash);
        if ($id === null) {
            try {
                return $this->db->insert('radio_songs', ['artist' => $artist, 'title' => $title, 'hash' => $hash, 'created_at' => $now, 'last_seen_at' => $now]);
            } catch (PDOException $e) {
                // Another request was faster.
                $id = $this->findSong($hash) ?? throw $e;
            }
        }
        $this->db->query('UPDATE {radio_songs} SET last_seen_at = ? WHERE id = ?', [$now, $id]);

        return $id;
    }

    /** Adds an entry only if the station played something else before. */
    public function play(int $station, int $song, int $now): void
    {
        $last = $this->db->value('SELECT song_id FROM {radio_plays} WHERE station_id = ? ORDER BY started_at DESC, id DESC LIMIT 1', [$station]);
        if ((int)$last !== $song) {
            $this->db->insert('radio_plays', ['station_id' => $station, 'song_id' => $song, 'started_at' => $now]);
        }
    }

    /** Listeners are summed up per hour. */
    public function sample(int $station, int $listeners, int $now): void
    {
        $hour = $now - $now % 3600;
        $add = fn(): int => $this->db->query(
            'UPDATE {radio_listeners} SET samples = samples + 1, total = total + ?, peak = CASE WHEN peak < ? THEN ? ELSE peak END WHERE station_id = ? AND hour = ?',
            [$listeners, $listeners, $listeners, $station, $hour],
        )->rowCount();
        if ($add() === 1) {
            return;
        }
        try {
            $this->db->insert('radio_listeners', ['station_id' => $station, 'hour' => $hour, 'samples' => 1, 'total' => $listeners, 'peak' => $listeners]);
        } catch (PDOException) {
            $add();
        }
    }

    /** @return list<Play> the newest first */
    public function recent(int $station, int $limit): array
    {
        return $this->plays('p.station_id = ?', [$station], $limit);
    }

    /** @return list<Play> started from $from until before $to, the newest first */
    public function between(int $station, int $from, int $to): array
    {
        return $this->plays('p.station_id = ? AND p.started_at >= ? AND p.started_at < ?', [$station, $from, $to], self::MAX_PLAYS);
    }

    /**
     * The titles before the running one. Pass one play more than wanted.
     *
     * @param list<Play> $plays the newest first
     * @return list<Play>
     */
    public static function earlier(array $plays, Status $status, int $limit): array
    {
        if ($status->songId !== null && ($plays[0]->songId ?? null) === $status->songId) {
            array_shift($plays);
        }

        return array_slice($plays, 0, $limit);
    }

    public function cleanup(int $historyDays, int $listenerDays, int $now): void
    {
        $this->db->query('DELETE FROM {radio_plays} WHERE started_at < ?', [$now - $historyDays * 86400]);
        $this->db->query('DELETE FROM {radio_listeners} WHERE hour < ?', [$now - $listenerDays * 86400]);
        // The day of grace protects a song which is just being stored.
        $this->db->query(
            'DELETE FROM {radio_songs} WHERE last_seen_at < ?
                AND NOT EXISTS (SELECT 1 FROM {radio_plays} p WHERE p.song_id = {radio_songs}.id)
                AND NOT EXISTS (SELECT 1 FROM {radio_status} st WHERE st.song_id = {radio_songs}.id)',
            [$now - 86400],
        );
    }

    /**
     * @param list<int> $params
     * @return list<Play>
     */
    private function plays(string $where, array $params, int $limit): array
    {
        $rows = $this->db->all(\sprintf(
            'SELECT p.song_id, p.started_at, s.artist, s.title FROM {radio_plays} p JOIN {radio_songs} s ON s.id = p.song_id
                WHERE %s ORDER BY p.started_at DESC, p.id DESC LIMIT %d',
            $where,
            $limit,
        ), $params);

        return array_map(
            static fn(array $row): Play => new Play((int)$row['song_id'], (string)$row['artist'], (string)$row['title'], (int)$row['started_at']),
            $rows,
        );
    }

    private function findSong(string $hash): ?int
    {
        $id = $this->db->value('SELECT id FROM {radio_songs} WHERE hash = ?', [$hash]);

        return $id === null ? null : (int)$id;
    }
}
