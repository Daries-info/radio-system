<?php

/**
 * The DJ account of a member on one Tonveil server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

final readonly class DjAccount
{
    /** Right to be a DJ. */
    public const string RIGHT = 'daries.radio-system.dj';

    /** Right to manage the DJs. */
    public const string MANAGE = 'daries.radio-system.djs';

    public function __construct(
        public int $id,
        public int $serverId,
        /** Null if the account is to be deleted. */
        public ?int $userId,
        /** Id in Tonveil, null until the account exists there. */
        public ?string $djId,
        public string $username,
        public string $token,
        public string $address,
        /** Last attempt to create the account, 0 for none. */
        public int $claimedAt,
        /** 0 while a linked account still has its old password. */
        public int $passwordSetAt,
        public string $syncError,
        public int $updatedAt,
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int)$row['id'],
            (int)$row['server_id'],
            isset($row['user_id']) ? (int)$row['user_id'] : null,
            isset($row['dj_id']) ? (string)$row['dj_id'] : null,
            (string)$row['username'],
            (string)$row['token'],
            (string)$row['address'],
            (int)$row['claimed_at'],
            (int)$row['password_set_at'],
            (string)$row['sync_error'],
            (int)$row['updated_at'],
        );
    }

    public static function newToken(): string
    {
        return \sprintf('rs-%s', bin2hex(random_bytes(16)));
    }

    /** Whether the name is one under which an account is being created. */
    public static function isToken(string $name): bool
    {
        return preg_match('/^rs-[0-9a-f]{32}\z/', $name) === 1;
    }
}
