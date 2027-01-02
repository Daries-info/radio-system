<?php

/**
 * Who may manage the library and when a server can be asked for it.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerCheck;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\Transport;

final class LibraryAccess
{
    /** Right to manage the titles of the servers. */
    public const string MANAGE = 'daries.radio-system.library';

    /** Why the titles of the server cannot be asked for now, null if they can. */
    public static function problem(Server $server): ?string
    {
        return self::connectionProblem($server) ?? ($server->readsMedia() ? null : TonveilError::Forbidden->value);
    }

    /** Why the server cannot be asked for anything now, whatever its key may. */
    public static function connectionProblem(Server $server): ?string
    {
        return match (true) {
            !Transport::available() => TonveilError::Unsupported->value,
            !$server->mayBeAsked(time()) => $server->state(),
            !ServerCheck::supports($server->version) => TonveilError::Version->value,
            default => null,
        };
    }
}
