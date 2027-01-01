<?php

/**
 * The right to send files to Tonveil, which only one run has at a time. It expires, so that a
 * run which died does not block the next ones.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Closure;
use Forenkern\Database\Connection;

final readonly class UploadLock
{
    /** Renewed every few seconds while a file is sent. */
    private const int SECONDS = 120;

    /** @param Closure(): int $clock */
    private function __construct(private Connection $db, private string $claim, private Closure $clock) {}

    /**
     * Null if another run holds it.
     *
     * @param Closure(): int $clock
     */
    public static function acquire(Connection $db, Closure $clock): ?self
    {
        $claim = bin2hex(random_bytes(16));
        $now = $clock();
        $taken = $db->query(
            'UPDATE {radio_upload_lock} SET claim = ?, claimed_until = ? WHERE id = 1 AND claimed_until <= ?',
            [$claim, $now + self::SECONDS, $now],
        )->rowCount() === 1;

        return $taken ? new self($db, $claim, $clock) : null;
    }

    /** Extends the right. False if it is lost. */
    public function renew(): bool
    {
        $now = ($this->clock)();
        $row = $this->db->row('SELECT claim, claimed_until FROM {radio_upload_lock} WHERE id = 1');
        if ($row === null || $row['claim'] !== $this->claim || (int)$row['claimed_until'] <= $now) {
            return false;
        }
        $this->db->update('radio_upload_lock', ['claimed_until' => $now + self::SECONDS], ['id' => 1, 'claim' => $this->claim]);

        return true;
    }

    public function release(): void
    {
        $this->db->update('radio_upload_lock', ['claim' => '', 'claimed_until' => 0], ['id' => 1, 'claim' => $this->claim]);
    }
}
