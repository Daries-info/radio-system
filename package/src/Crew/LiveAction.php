<?php

/**
 * What the crew can do on air.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

/** The values name the entries of the admin log. */
enum LiveAction: string
{
    case Skip = 'skip';
    case OnAir = 'on_air';
    case Disconnect = 'disconnect';
}
