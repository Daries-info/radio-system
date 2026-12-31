<?php

/**
 * Where a DJ account stands.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

enum DjState: string
{
    /** The server has another address by now, nothing is sent until that is confirmed. */
    case Moved = 'moved';
    case Removing = 'removing';
    /** The member may not be a DJ now, the account has no stream. */
    case Locked = 'locked';
    /** The account is gone on the server. */
    case Missing = 'missing';
    case Error = 'error';
    /** The member has to choose a password, there is no account yet. */
    case Waiting = 'waiting';
    /** A linked account whose password the member has not changed. */
    case OldPassword = 'old_password';
    case Active = 'active';

    public static function of(DjAccount $account, string $address, ?Member $member): self
    {
        return match (true) {
            $account->address !== $address => self::Moved,
            $account->userId === null => self::Removing,
            $member === null || !$member->allowed => self::Locked,
            $account->syncError === self::Missing->value => self::Missing,
            $account->syncError !== '' => self::Error,
            $account->djId === null => self::Waiting,
            $account->passwordSetAt === 0 => self::OldPassword,
            default => self::Active,
        };
    }
}
