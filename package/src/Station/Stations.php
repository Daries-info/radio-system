<?php

/**
 * The stored stations.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Station;

use Forenkern\Database\Connection;
use Forenkern\User\User;

final readonly class Stations
{
    public function __construct(private Connection $db) {}

    public function find(int $id): ?Station
    {
        $row = $this->db->row('SELECT * FROM {radio_stations} WHERE id = ?', [$id]);

        return $row === null ? null : Station::fromRow($row);
    }

    /** @return list<Station> in the chosen order */
    public function all(): array
    {
        return array_map(Station::fromRow(...), $this->db->all('SELECT * FROM {radio_stations} ORDER BY sort, id'));
    }

    /** @return list<Station> */
    public function visibleTo(User $user): array
    {
        return array_values(array_filter($this->all(), static fn(Station $station): bool => $station->visibleTo($user)));
    }

    /** @return list<Station> active stations whose server can be asked for title and listeners */
    public function withStatus(): array
    {
        return array_values(array_filter($this->all(), static fn(Station $station): bool => $station->active && $station->source->hasStatus()));
    }

    public function activeCount(): int
    {
        return $this->db->count('SELECT COUNT(*) FROM {radio_stations} WHERE active = 1');
    }

    /** Sort number which puts a new station at the end. */
    public function nextSort(): int
    {
        return (int)$this->db->value('SELECT MAX(sort) FROM {radio_stations}') + 1;
    }

    /**
     * Creates the station if the id is null.
     *
     * @param array<string, int|string> $data columns without id and times
     */
    public function save(?int $id, array $data): int
    {
        $now = time();
        if ($id === null) {
            return $this->db->insert('radio_stations', $data + ['created_at' => $now, 'updated_at' => $now]);
        }
        $this->db->update('radio_stations', $data + ['updated_at' => $now], ['id' => $id]);

        return $id;
    }

    public function delete(int $id): void
    {
        $this->db->delete('radio_stations', ['id' => $id]);
    }
}
