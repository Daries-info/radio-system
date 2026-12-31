<?php

/**
 * The right to change the accounts of one server. It expires, so that a run which died does
 * not block the next ones.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

use Closure;
use Forenkern\Database\Connection;

final readonly class DjLock
{
    /** Longer than any single request to the server. */
    private const int SECONDS = 60;

    /** @param Closure(): int $clock */
    private function __construct(private Connection $db, private int $server, private string $claim, private Closure $clock) {}

    /**
     * Null if another run holds the server.
     *
     * @param Closure(): int $clock
     */
    public static function acquire(Connection $db, int $server, Closure $clock): ?self
    {
        $claim = bin2hex(random_bytes(16));
        $now = $clock();
        $taken = $db->query(
            'UPDATE {radio_servers} SET dj_claim = ?, dj_sync_until = ? WHERE id = ? AND dj_sync_until <= ?',
            [$claim, $now + self::SECONDS, $server, $now],
        )->rowCount() === 1;

        return $taken ? new self($db, $server, $claim, $clock) : null;
    }

    /** Extends the right. False if it is lost. */
    public function renew(): bool
    {
        $now = ($this->clock)();
        $row = $this->db->row('SELECT dj_claim, dj_sync_until FROM {radio_servers} WHERE id = ?', [$this->server]);
        if ($row === null || $row['dj_claim'] !== $this->claim || (int)$row['dj_sync_until'] <= $now) {
            return false;
        }
        $this->db->update('radio_servers', ['dj_sync_until' => $now + self::SECONDS], ['id' => $this->server, 'dj_claim' => $this->claim]);

        return true;
    }

    public function release(): void
    {
        $this->db->update('radio_servers', ['dj_claim' => '', 'dj_sync_until' => 0], ['id' => $this->server, 'dj_claim' => $this->claim]);
    }
}
