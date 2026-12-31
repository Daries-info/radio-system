<?php

/**
 * How an action of the crew ended.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

enum LiveResult
{
    case Done;
    /** Nothing to do any more: something else is on air or waiting. */
    case Moot;
    case Failed;
    /** May or may not have been carried out. */
    case Unknown;
}
