<?php

/**
 * The stored servers.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use Forenkern\Database\Connection;

final readonly class Servers
{
    public function __construct(private Connection $db) {}

    public function find(int $id): ?Server
    {
        $row = $this->db->row('SELECT * FROM {radio_servers} WHERE id = ?', [$id]);

        return $row === null ? null : Server::fromRow($row);
    }

    /** @return list<Server> by name */
    public function all(): array
    {
        return array_map(Server::fromRow(...), $this->db->all('SELECT * FROM {radio_servers} ORDER BY name, id'));
    }

    /**
     * Servers to check now. Not those which wait for a confirmation, and not after a refused
     * key: Tonveil blocks an address which keeps trying.
     *
     * @return list<Server>
     */
    public function due(int $now): array
    {
        return array_values(array_filter($this->all(), static fn(Server $server): bool => $server->nextCheckAt <= $now
            && $server->error !== TonveilError::Unauthorized
            && $server->error !== TonveilError::Key
            && ($server->trust !== Trust::None || $server->pendingCertificate === '')));
    }

    /**
     * Creates the server if the id is null. With a new revision.
     *
     * @param array<string, int|string|null> $data columns without id, revision and times
     */
    public function save(?int $id, array $data): int
    {
        $now = time();
        $data += ['updated_at' => $now, 'revision' => bin2hex(random_bytes(16))];
        if ($id === null) {
            return $this->db->insert('radio_servers', $data + ['created_at' => $now, 'permissions' => '', 'stream_ids' => '']);
        }
        $this->db->update('radio_servers', $data, ['id' => $id]);

        return $id;
    }

    /**
     * Stores the result of a check, unless address, key or trust changed meanwhile.
     *
     * @param array<string, int|string|null> $data
     */
    public function record(Server $checked, array $data): void
    {
        $this->db->update('radio_servers', $data, ['id' => $checked->id, 'revision' => $checked->revision]);
    }

    public function delete(int $id): void
    {
        $this->db->delete('radio_servers', ['id' => $id]);
    }
}
