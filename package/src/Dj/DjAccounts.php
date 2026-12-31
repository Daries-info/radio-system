<?php

/**
 * The stored DJ accounts and the stations on which they may send.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

use Forenkern\Database\Connection;

final readonly class DjAccounts
{
    public function __construct(private Connection $db) {}

    public function find(int $id): ?DjAccount
    {
        $row = $this->db->row('SELECT * FROM {radio_djs} WHERE id = ?', [$id]);

        return $row === null ? null : DjAccount::fromRow($row);
    }

    public function ofMember(int $server, int $user): ?DjAccount
    {
        $row = $this->db->row('SELECT * FROM {radio_djs} WHERE server_id = ? AND user_id = ?', [$server, $user]);

        return $row === null ? null : DjAccount::fromRow($row);
    }

    /** The account with this Tonveil id, also one which is to be deleted. */
    public function ofDj(int $server, string $djId): ?DjAccount
    {
        $row = $this->db->row('SELECT * FROM {radio_djs} WHERE server_id = ? AND dj_id = ?', [$server, $djId]);

        return $row === null ? null : DjAccount::fromRow($row);
    }

    /** @return list<DjAccount> */
    public function ofUser(int $user): array
    {
        return $this->list('SELECT * FROM {radio_djs} WHERE user_id = ? ORDER BY server_id', [$user]);
    }

    /** @return list<DjAccount> */
    public function ofServer(int $server): array
    {
        return $this->list('SELECT * FROM {radio_djs} WHERE server_id = ? ORDER BY id', [$server]);
    }

    /** @return list<DjAccount> */
    public function all(): array
    {
        return $this->list('SELECT * FROM {radio_djs} ORDER BY id', []);
    }

    public function add(int $server, int $user, string $address, ?string $djId = null, string $username = ''): int
    {
        $now = time();

        return $this->db->insert('radio_djs', [
            'server_id' => $server, 'user_id' => $user, 'address' => $address, 'dj_id' => $djId, 'username' => $username,
            'token' => DjAccount::newToken(), 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** @param array<string, int|string|null> $data */
    public function update(int $id, array $data): void
    {
        $this->db->update('radio_djs', $data + ['updated_at' => time()], ['id' => $id]);
    }

    /** Notes the result of a comparison, which is no change of the account. */
    public function note(int $id, string $error): void
    {
        $this->db->update('radio_djs', ['sync_error' => $error], ['id' => $id]);
    }

    /**
     * Reserves the account for an attempt to create it. False if another one is under way.
     */
    public function claim(int $id, int $now, int $seconds): bool
    {
        return $this->db->query(
            'UPDATE {radio_djs} SET claimed_at = ? WHERE id = ? AND dj_id IS NULL AND claimed_at <= ?',
            [$now, $id, $now - $seconds],
        )->rowCount() === 1;
    }

    /** Takes the account from its member. The row stays until the server has deleted the account. */
    public function remove(int $id): void
    {
        $this->db->delete('radio_dj_stations', ['account_id' => $id]);
        $account = $this->find($id);
        if ($account !== null && $account->djId === null && $account->claimedAt === 0) {
            // Nothing exists on the server.
            $this->delete($id);

            return;
        }
        $this->update($id, ['user_id' => null, 'sync_error' => '']);
    }

    /** Number of accounts which the member had. */
    public function removeMember(int $user): int
    {
        $accounts = $this->ofUser($user);
        foreach ($accounts as $account) {
            $this->remove($account->id);
        }

        return count($accounts);
    }

    public function delete(int $id): void
    {
        $this->db->delete('radio_djs', ['id' => $id]);
    }

    /** @return list<int> stations on which the account may send */
    public function stationIds(int $id): array
    {
        return array_map(intval(...), $this->db->column('SELECT station_id FROM {radio_dj_stations} WHERE account_id = ? ORDER BY station_id', [$id]));
    }

    /** @param list<int> $stations */
    public function setStations(int $id, array $stations): void
    {
        $this->db->transaction(function () use ($id, $stations): void {
            $this->db->delete('radio_dj_stations', ['account_id' => $id]);
            foreach (array_unique($stations) as $station) {
                $this->db->insert('radio_dj_stations', ['account_id' => $id, 'station_id' => $station]);
            }
        });
    }

    /** @return list<string> ids of the streams behind the stations of the account */
    public function streams(DjAccount $account): array
    {
        return array_map(strval(...), $this->db->column(
            'SELECT s.stream_id FROM {radio_dj_stations} a JOIN {radio_stations} s ON s.id = a.station_id
                WHERE a.account_id = ? AND s.server_id = ? AND s.stream_id IS NOT NULL',
            [$account->id, $account->serverId],
        ));
    }

    /**
     * @param list<int|string> $params
     * @return list<DjAccount>
     */
    private function list(string $sql, array $params): array
    {
        return array_map(DjAccount::fromRow(...), $this->db->all($sql, $params));
    }
}
