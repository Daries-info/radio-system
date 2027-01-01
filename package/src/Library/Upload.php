<?php

/**
 * A file on its way into the library.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

final readonly class Upload
{
    public function __construct(
        public int $id,
        public int $serverId,
        public ?int $userId,
        public string $token,
        public string $name,
        public int $size,
        public string $type,
        /** Title whose file is replaced, empty for a new one. */
        public string $mediaId,
        public string $mediaPath,
        public UploadState $state,
        public string $error,
        public string $foundId,
        public bool $foundRemoved,
        public int $attempts,
        public bool $unclear,
        public int $runAt,
        public int $updatedAt,
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int)$row['id'],
            (int)$row['server_id'],
            $row['user_id'] === null ? null : (int)$row['user_id'],
            (string)$row['token'],
            (string)$row['name'],
            (int)$row['size'],
            (string)$row['type'],
            (string)$row['media_id'],
            (string)$row['media_path'],
            UploadState::from((string)$row['state']),
            (string)$row['error'],
            (string)$row['found_id'],
            (bool)$row['found_removed'],
            (int)$row['attempts'],
            (bool)$row['unclear'],
            (int)$row['run_at'],
            (int)$row['updated_at'],
        );
    }

    public function replaces(): bool
    {
        return $this->mediaId !== '';
    }
}
