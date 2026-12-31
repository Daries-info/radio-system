<?php

/**
 * How setting a DJ password ended.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

enum DjResult: string
{
    case Saved = 'saved';
    case NameTaken = 'name_taken';
    /** Another attempt to create the account is under way. */
    case Busy = 'busy';
    case Unavailable = 'unavailable';
    /** The server did not answer, the change may have been made. */
    case Unknown = 'unknown';
    /** The account is gone on the server. */
    case Missing = 'missing';
    case Refused = 'refused';
}
