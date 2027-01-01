<?php

/**
 * The stored uploads.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Forenkern\Database\Connection;

final readonly class Uploads
{
    public function __construct(private Connection $db) {}

    public function find(int $id): ?Upload
    {
        return $this->one('id = ?', [$id]);
    }

    public function ofToken(string $token): ?Upload
    {
        return $this->one('token = ?', [$token]);
    }

    /** An unfinished upload of the same file, to go on with it. */
    public function resumable(int $server, int $user, string $name, int $size, string $type, string $media): ?Upload
    {
        return $this->one(
            'server_id = ? AND user_id = ? AND name = ? AND size = ? AND type = ? AND media_id = ? AND state = ?',
            [$server, $user, $name, $size, $type, $media, UploadState::Receiving->value],
        );
    }

    public function add(int $server, int $user, string $name, int $size, string $type, string $media, int $now): Upload
    {
        $id = $this->db->insert('radio_uploads', [
            'server_id' => $server, 'user_id' => $user, 'token' => bin2hex(random_bytes(16)), 'name' => $name, 'size' => $size,
            'type' => $type, 'media_id' => $media, 'state' => UploadState::Receiving->value, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $this->find($id) ?? throw new \RuntimeException('The upload was not stored.');
    }

    /** @param array<string, int|string|null> $data */
    public function update(int $id, array $data, int $now): void
    {
        $this->db->update('radio_uploads', $data + ['updated_at' => $now], ['id' => $id]);
    }

    /**
     * Changes the upload only if it still is in the state. Returns whether it was.
     *
     * @param array<string, int|string|null> $data
     */
    public function move(int $id, UploadState $from, UploadState $to, int $now, array $data = []): bool
    {
        return $this->db->update('radio_uploads', $data + ['state' => $to->value, 'updated_at' => $now], ['id' => $id, 'state' => $from->value]) === 1;
    }

    /** A title out of the bin: nothing offers to restore it any more. */
    public function restored(int $server, string $media): void
    {
        $this->db->update('radio_uploads', ['found_removed' => 0], ['server_id' => $server, 'found_id' => $media]);
    }

    /** Not while it is being sent. Returns whether it was removed. */
    public function delete(int $id): bool
    {
        return $this->db->query('DELETE FROM {radio_uploads} WHERE id = ? AND state <> ?', [$id, UploadState::Sending->value])->rowCount() === 1;
    }

    /** @return list<Upload> newest first, the latest 200 unless all are asked for */
    public function ofServer(int $server, bool $all = false): array
    {
        return $this->many(\sprintf('server_id = ? ORDER BY id DESC%s', $all ? '' : ' LIMIT 200'), [$server]);
    }

    /** @return list<Upload> */
    public function receiving(): array
    {
        return $this->many('state = ?', [UploadState::Receiving->value]);
    }

    /** The oldest one which can be sent now. */
    public function nextDue(int $now): ?Upload
    {
        return $this->one('state = ? AND run_at <= ? ORDER BY id LIMIT 1', [UploadState::Queued->value, $now]);
    }

    /** Seconds until the next one can be sent, null if none waits. */
    public function nextRun(int $now): ?int
    {
        $time = $this->db->value('SELECT MIN(run_at) FROM {radio_uploads} WHERE state = ?', [UploadState::Queued->value]);

        return $time === null ? null : max(0, (int)$time - $now);
    }

    /** For rows which a run left behind: the caller holds the only right to send. Others go first. */
    public function requeueSending(int $now): void
    {
        $this->db->update(
            'radio_uploads',
            ['state' => UploadState::Queued->value, 'run_at' => $now + 60, 'updated_at' => $now],
            ['state' => UploadState::Sending->value],
        );
    }

    /** Whether a run has something to do, also one which has to clean up after a run that died. */
    public function waiting(int $now): bool
    {
        return (int)$this->db->value(
            'SELECT COUNT(*) FROM {radio_uploads} WHERE state = ? OR (state = ? AND run_at <= ?)',
            [UploadState::Sending->value, UploadState::Queued->value, $now],
        ) > 0;
    }

    /**
     * Abandoned and old finished uploads.
     *
     * @return list<Upload>
     */
    public function stale(int $receivingBefore, int $finishedBefore): array
    {
        return $this->many(
            '(state = ? AND updated_at < ?) OR (state IN (?, ?) AND updated_at < ?)',
            [UploadState::Receiving->value, $receivingBefore, UploadState::Done->value, UploadState::Failed->value, $finishedBefore],
        );
    }

    /**
     * Forgets a member. Unfinished uploads are returned to be removed, complete ones are still handed over.
     *
     * @return list<Upload>
     */
    public function forgetMember(int $user): array
    {
        $unfinished = $this->many('user_id = ? AND state = ?', [$user, UploadState::Receiving->value]);
        $this->db->update('radio_uploads', ['user_id' => null], ['user_id' => $user]);

        return $unfinished;
    }

    /** @param list<int|string> $values */
    private function one(string $where, array $values): ?Upload
    {
        $row = $this->db->row(\sprintf('SELECT * FROM {radio_uploads} WHERE %s', $where), $values);

        return $row === null ? null : Upload::fromRow($row);
    }

    /**
     * @param list<int|string> $values
     * @return list<Upload>
     */
    private function many(string $where, array $values): array
    {
        return array_map(Upload::fromRow(...), $this->db->all(\sprintf('SELECT * FROM {radio_uploads} WHERE %s', $where), $values));
    }
}
